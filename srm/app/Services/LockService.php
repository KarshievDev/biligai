<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use App\Support\LockPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class LockService
{
    private const TAMPER = ['ESCAPE_ATTEMPT', 'ACCESSIBILITY_DISABLED', 'OVERLAY_REVOKED', 'TIME_CHANGED'];
    private const PARENT_ALERT = ['ACCESSIBILITY_DISABLED', 'TIME_CHANGED'];
    public const EVENT_TYPES = [
        'ACK', 'HEARTBEAT', 'ESCAPE_ATTEMPT', 'ACCESSIBILITY_DISABLED', 'OVERLAY_REVOKED', 'TIME_CHANGED',
        'REBOOT', 'NETWORK_LOST', 'NETWORK_RESTORED', 'UNLOCKED_LOCAL', 'FAILSAFE_TRIGGERED',
    ];

    public static function newOverrideSecret(): string
    {
        return Crypt::encryptString(bin2hex(random_bytes(24)));
    }

    /** Imzolangan policy: server vaqti bo'yicha qolgan vaqt + hard cap + whitelist. */
    public static function issuePolicy(object $lock, string $plannedEnd, int $hardCapMs, bool $materials): array
    {
        $nowMs = DbUtil::nowMs();
        $contacts = DB::table('whitelist_contacts')->where('student_id', $lock->student_id)->where('status', 'APPROVED')->get();
        $policy = [
            'v' => 1,
            'lock_session_id' => (int) $lock->id,
            'lesson_session_id' => (int) $lock->session_id,
            'student_id' => (int) $lock->student_id,
            'issued_server_time_ms' => $nowMs,
            'remaining_ms' => max(0, DbUtil::ts($plannedEnd)->getTimestamp() * 1000 - $nowMs),
            'hard_cap_ms' => $hardCapMs,
            'allow' => [
                'emergency_numbers' => config('focus.emergency_numbers'),
                'whitelist' => $contacts->map(fn ($c) => ['label' => $c->label, 'e164' => Crypt::decryptString($c->phone_enc)])->all(),
                'sms' => true,
                'materials' => $materials,
            ],
            'offline_unlock_secret' => Crypt::decryptString($lock->override_secret),
            'nonce' => (string) Str::uuid(),
        ];
        $signed = LockPolicy::sign($policy);
        DB::table('lock_sessions')->where('id', $lock->id)->update(['policy_hash' => substr(hash('sha256', $signed['signature']), 0, 64)]);
        return ['policy' => $policy] + $signed;
    }

    public static function own(object $user, int $lockId): object
    {
        $lock = DB::table('lock_sessions')->where('id', $lockId)->first();
        if (!$lock || (int) $lock->student_id !== (int) $user->id) {
            Err::fail('NOT_FOUND', 'Lock topilmadi', 404);
        }
        return $lock;
    }

    public static function ack(object $user, int $lockId, string $mode, bool $ok, ?string $error): array
    {
        $lock = self::own($user, $lockId);
        // Faqat PENDING lock LOCKED bo'la oladi (FAILED/UNLOCKED/LOCKED qayta "jonlantirilmaydi")
        if ($lock->status !== 'PENDING') {
            return self::state($user, $lockId);
        }
        $now = DbUtil::nowStr();
        if ($ok) {
            DB::table('lock_sessions')->where('id', $lockId)->update([
                'status' => 'LOCKED', 'locked_at' => $now, 'enforcement_mode' => $mode, 'last_heartbeat_at' => $now,
            ]);
            self::logEvents($lock, [['type' => 'ACK', 'payload' => ['mode' => $mode]]]);
            $student = DB::table('users')->where('id', $lock->student_id)->first();
            $full = in_array($mode, ['ANDROID_DEVICE_OWNER', 'IOS_MDM_SINGLE_APP'], true);
            Notifier::notifyMany(Access::parentIds((int) $lock->student_id), 'CHILD_LOCKED', 'Dars boshlandi',
                "{$student->full_name} darsga keldi, telefon ".($full ? 'bloklandi' : 'qisman bloklandi').'.',
                ['studentId' => (int) $lock->student_id, 'sessionId' => (int) $lock->session_id]);
        } else {
            DB::table('lock_sessions')->where('id', $lockId)->update(['status' => 'FAILED']);
            self::logEvents($lock, [['type' => 'FAILSAFE_TRIGGERED', 'payload' => ['error' => $error ?? 'enforce failed']]]);
        }
        return self::state($user, $lockId);
    }

    /** @param array<int,array{type:string,payload?:array,deviceElapsedMs?:int,deviceWallMs?:int}> $events */
    public static function logEvents(object $lock, array $events): void
    {
        if (!$events) {
            return;
        }
        $now = DbUtil::nowStr();
        $rows = array_map(fn ($e) => [
            'lock_id' => $lock->id, 'type' => $e['type'], 'payload' => DbUtil::json($e['payload'] ?? []),
            'device_elapsed_ms' => $e['deviceElapsedMs'] ?? null, 'device_wall_ms' => $e['deviceWallMs'] ?? null,
            'server_received_at' => $now,
        ], $events);
        DB::table('lock_events')->insert($rows);

        $tamper = array_values(array_filter($events, fn ($e) => in_array($e['type'], self::TAMPER, true)));
        if (!$tamper) {
            return;
        }
        DB::table('lock_sessions')->where('id', $lock->id)->increment('tamper_count', count($tamper));
        foreach ($tamper as $t) {
            if (in_array($t['type'], self::PARENT_ALERT, true)
                && Cache::add("tamper:{$lock->id}:{$t['type']}", 1, 600)) {
                Notifier::notifyMany(Access::parentIds((int) $lock->student_id), 'CHILD_TAMPER', 'Ogohlantirish',
                    'Farzandingiz telefonidagi dars bloki buzilgan bo\'lishi mumkin.',
                    ['studentId' => (int) $lock->student_id, 'type' => $t['type']]);
            }
        }
    }

    public static function heartbeat(object $user, int $lockId, ?int $elapsedMs, ?int $wallMs, array $events): array
    {
        $lock = self::own($user, $lockId);
        DB::table('lock_sessions')->where('id', $lockId)->update(['last_heartbeat_at' => DbUtil::nowStr()]);
        DB::table('devices')->where('id', $lock->device_id)->update(['last_seen_at' => DbUtil::nowStr()]);
        self::logEvents($lock, array_merge([['type' => 'HEARTBEAT', 'deviceElapsedMs' => $elapsedMs, 'deviceWallMs' => $wallMs]], $events));
        return self::state($user, $lockId);
    }

    /** Qurilma haqiqiy holatni shu endpoint orqali bilib turadi (push'ga bog'liq emas). */
    public static function state(object $user, int $lockId): array
    {
        $lock = self::own($user, $lockId);
        LessonService::housekeepingThrottled();
        $lock = DB::table('lock_sessions')->where('id', $lockId)->first();
        $session = DB::table('lesson_sessions')->where('id', $lock->session_id)->first();
        $nowMs = DbUtil::nowMs();
        $ended = in_array($lock->status, ['UNLOCKED', 'FAILED'], true) || $session->status === 'ENDED';
        return [
            'status' => $lock->status,
            'unlockNow' => $ended,
            'unlockReason' => $lock->unlock_reason,
            'serverTimeMs' => $nowMs,
            'remainingMs' => $ended ? 0 : max(0, DbUtil::ts($session->planned_end_at)->getTimestamp() * 1000 - $nowMs),
            'hardCapRemainingMs' => max(0, DbUtil::ts($lock->hard_cap_unlock_at)->getTimestamp() * 1000 - $nowMs),
        ];
    }

    public static function unlockReport(object $user, int $lockId, string $reason): void
    {
        $lock = self::own($user, $lockId);
        if (in_array($lock->status, ['PENDING', 'LOCKED'], true)) {
            self::finish($lock, $reason);
            self::logEvents($lock, [['type' => 'UNLOCKED_LOCAL', 'payload' => ['reason' => $reason]]]);
        }
    }

    public static function verifyOfflineCode(object $user, int $lockId, string $code): array
    {
        $lock = self::own($user, $lockId);
        if (!in_array($lock->status, ['PENDING', 'LOCKED'], true)) {
            return self::state($user, $lockId);
        }
        // 8 xonali kodni terib topishga qarshi: bitta lock uchun 10 daqiqada 5 urinish
        $rl = "offline-code:{$lock->id}";
        if (RateLimiter::tooManyAttempts($rl, 5)) {
            Err::fail('RATE_LIMITED', "Juda ko'p urinish. Keyinroq qayta urining", 429);
        }
        $secret = Crypt::decryptString($lock->override_secret);
        if (!LockPolicy::verifyOfflineCode($secret, trim($code), DbUtil::nowMs())) {
            RateLimiter::hit($rl, 600);
            Err::fail('BAD_OFFLINE_CODE', "Oflayn kod noto'g'ri yoki muddati o'tgan");
        }
        self::finish($lock, 'OFFLINE_CODE');
        self::logEvents($lock, [['type' => 'UNLOCKED_LOCAL', 'payload' => ['reason' => 'OFFLINE_CODE']]]);
        return self::state($user, $lockId);
    }

    /** Bitta lock'ni tugatadi (idempotent). */
    public static function finish(object $lock, string $reason): bool
    {
        $n = DB::table('lock_sessions')->where('id', $lock->id)->whereIn('status', ['PENDING', 'LOCKED'])
            ->update(['status' => 'UNLOCKED', 'unlocked_at' => DbUtil::nowStr(), 'unlock_reason' => $reason]);
        return $n > 0;
    }

    /** @param int[]|null $studentIds @return object[] ochilgan lock'lar */
    public static function unlockAll(int $sessionId, string $reason, ?array $studentIds = null): array
    {
        $q = DB::table('lock_sessions')->where('session_id', $sessionId)->whereIn('status', ['PENDING', 'LOCKED']);
        if ($studentIds !== null) {
            $q->whereIn('student_id', $studentIds);
        }
        $opened = [];
        foreach ($q->get() as $l) {
            if (self::finish($l, $reason)) {
                $opened[] = $l;
            }
        }
        return $opened;
    }

    public static function override(object $actor, int $sessionId, ?array $studentIds, string $reason): int
    {
        $s = DB::table('lesson_sessions')->where('id', $sessionId)->where('center_id', $actor->center_id)->first();
        abort_if(!$s, 404);
        abort_if($actor->role === 'TEACHER' && (int) $s->teacher_id !== (int) $actor->id, 403);
        $opened = self::unlockAll($sessionId, in_array($actor->role, ['ADMIN', 'DIRECTOR'], true) ? 'ADMIN_OVERRIDE' : 'TEACHER_OVERRIDE', $studentIds);
        foreach ($opened as $l) {
            Notifier::push([(int) $l->student_id], ['type' => 'LOCK_OVERRIDE', 'lockId' => (int) $l->id]);
            Notifier::notifyMany(Access::parentIds((int) $l->student_id), 'CHILD_OVERRIDE', 'Telefon blokdan chiqarildi',
                "O'qituvchi farzandingiz telefonini muddatidan oldin ochdi: {$reason}", ['studentId' => (int) $l->student_id]);
        }
        DbUtil::audit((int) $actor->center_id, (int) $actor->id, 'LOCK_OVERRIDE', 'LessonSession', $sessionId,
            ['reason' => $reason, 'studentIds' => array_map(fn ($l) => (int) $l->student_id, $opened)]);
        return count($opened);
    }

    public static function overrideOne(object $actor, int $lockId, string $reason): int
    {
        $l = DB::table('lock_sessions')->where('id', $lockId)->first();
        abort_if(!$l, 404);
        return self::override($actor, (int) $l->session_id, [(int) $l->student_id], $reason);
    }

    public static function offlineCodeFor(object $actor, int $lockId): array
    {
        $l = DB::table('lock_sessions as l')->join('lesson_sessions as s', 's.id', '=', 'l.session_id')
            ->where('l.id', $lockId)->select('l.*', 's.teacher_id', 's.center_id')->first();
        abort_if(!$l, 404);
        if ($actor->role === 'PARENT') {
            Access::parentChild($actor, (int) $l->student_id);
        } elseif ($actor->role === 'TEACHER') {
            abort_if((int) $l->teacher_id !== (int) $actor->id, 403);
        } else {
            abort_if((int) $l->center_id !== (int) $actor->center_id, 403);
        }
        abort_if($l->status === 'UNLOCKED', 409, 'Allaqachon ochilgan');
        return [
            'code' => LockPolicy::offlineCode(Crypt::decryptString($l->override_secret), DbUtil::nowMs()),
            'validForMs' => LockPolicy::OFFLINE_WINDOW_MS,
        ];
    }
}
