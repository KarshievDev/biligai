<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use App\Support\Qr;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class LessonService
{
    // ---------- yordamchilar ----------

    public static function ownLesson(object $user, int $lessonId): object
    {
        $l = DB::table('lessons')->where('id', $lessonId)->where('center_id', $user->center_id)->first();
        abort_if(!$l, 404, 'Dars topilmadi');
        abort_if($user->role === 'TEACHER' && (int) $l->teacher_id !== (int) $user->id, 403, 'Bu sizning darsingiz emas');
        return $l;
    }

    public static function ownSession(object $user, int $sessionId): object
    {
        $s = DB::table('lesson_sessions')->where('id', $sessionId)->where('center_id', $user->center_id)->first();
        abort_if(!$s, 404, 'Sessiya topilmadi');
        abort_if($user->role === 'TEACHER' && (int) $s->teacher_id !== (int) $user->id, 403);
        return $s;
    }

    private static function sessionSecret(object $session): string
    {
        return Crypt::decryptString($session->qr_secret);
    }

    // ---------- dars boshlash ----------

    public static function captureNonce(object $user, int $lessonId): array
    {
        self::ownLesson($user, $lessonId);
        $nonce = Str::random(24);
        Cache::put("capture:{$user->id}:{$lessonId}", $nonce, 60);
        return ['nonce' => $nonce, 'expiresInSec' => 60];
    }

    public static function start(object $user, int $lessonId, ?UploadedFile $photo, string $captureNonce, array $clientMeta): array
    {
        $lesson = self::ownLesson($user, $lessonId);
        $settings = Settings::forCenter((int) $user->center_id);
        $now = DbUtil::now();

        if ($lesson->status !== 'SCHEDULED') {
            Err::fail('LESSON_STATE', 'Dars allaqachon boshlangan yoki yakunlangan', 409);
        }
        $start = DbUtil::ts($lesson->planned_start_at);
        $end = DbUtil::ts($lesson->planned_end_at);
        if ($now->lt($start->copy()->subMinutes((int) $settings['lesson_start_window_min'])) || $now->gte($end)) {
            Err::fail('OUT_OF_WINDOW', 'Darsni hozir boshlash mumkin emas (vaqt oynasidan tashqari)');
        }
        if (!$photo || !$photo->isValid() || $photo->getSize() > 8 * 1024 * 1024) {
            Err::fail('PHOTO_REQUIRED', 'Dars boshlash rasmi kerak (jpeg/png/webp, <= 8MB)');
        }
        // Bir martalik capture nonce: galereyadagi eski rasm bilan davom etib bo'lmaydi.
        $stored = Cache::pull("capture:{$user->id}:{$lessonId}");
        if (!$stored || !hash_equals((string) $stored, $captureNonce)) {
            Err::fail('NONCE_INVALID', 'Rasm nonce yaroqsiz yoki muddati o\'tgan: kameradan qayta oling');
        }

        $teacher = DB::table('users')->where('id', $lesson->teacher_id)->first();
        $group = DB::table('groups')->where('id', $lesson->group_id)->first();
        $tz = Settings::timezone((int) $user->center_id);
        $watermark = Str::ascii("{$teacher->full_name} | {$group->name} | ".$now->copy()->setTimezone($tz)->format('Y-m-d H:i:s'));
        $jpeg = self::watermark((string) file_get_contents($photo->getRealPath()), $watermark);

        $key = 'lesson_start_photo/'.$now->format('Y/m').'/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($key, $jpeg);
        $sha = hash('sha256', $jpeg);

        $sessionId = DB::transaction(function () use ($user, $lesson, $key, $jpeg, $sha, $now, $end, $watermark, $clientMeta) {
            $claimed = DB::table('lessons')->where('id', $lesson->id)->where('status', 'SCHEDULED')->update(['status' => 'LIVE']);
            if ($claimed === 0) {
                Err::fail('LESSON_STATE', 'Dars allaqachon boshlangan', 409);
            }
            $fileId = DbUtil::insert('files', [
                'center_id' => $user->center_id, 'owner_id' => $user->id, 'purpose' => 'LESSON_START_PHOTO',
                'object_key' => $key, 'mime' => 'image/jpeg', 'size_bytes' => strlen($jpeg), 'sha256' => $sha,
            ]);
            $sid = DbUtil::insert('lesson_sessions', [
                'center_id' => $user->center_id, 'lesson_id' => $lesson->id, 'teacher_id' => $lesson->teacher_id,
                'started_at' => $now->format('Y-m-d H:i:s'), 'planned_end_at' => $end->format('Y-m-d H:i:s'),
                'lock_options' => DbUtil::json(['materials_during_lock' => false]),
                'qr_secret' => Crypt::encryptString(bin2hex(random_bytes(32))),
            ]);
            DB::table('lesson_start_photos')->insert([
                'session_id' => $sid, 'file_id' => $fileId, 'server_captured_at' => $now->format('Y-m-d H:i:s'),
                'device_meta' => DbUtil::json($clientMeta), 'sha256' => $sha, 'watermark_text' => $watermark,
            ]);
            DbUtil::audit((int) $user->center_id, (int) $user->id, 'LESSON_START', 'LessonSession', $sid);
            return $sid;
        });

        return ['sessionId' => $sessionId, 'plannedEndAt' => DbUtil::iso($end->format('Y-m-d H:i:s')), 'qr' => self::currentQr($sessionId)];
    }

    /** GD bilan pastki qismga qora panel va matn (watermark). */
    private static function watermark(string $bytes, string $text): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            Err::fail('PHOTO_INVALID', 'Rasm formati noto\'g\'ri');
        }
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            Err::fail('PHOTO_INVALID', 'Rasmni o\'qib bo\'lmadi');
        }
        if (imagesx($img) > 1920) {
            $img = imagescale($img, 1920);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $bar = 32;
        imagealphablending($img, true);
        imagefilledrectangle($img, 0, $h - $bar, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, 40));
        imagestring($img, 5, 10, $h - $bar + 8, $text, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagejpeg($img, null, 82);
        $out = (string) ob_get_clean();
        imagedestroy($img);
        return $out;
    }

    // ---------- QR ----------

    public static function currentQr(int $sessionId): ?array
    {
        $s = DB::table('lesson_sessions')->where('id', $sessionId)->first();
        if (!$s || $s->status !== 'LIVE') {
            return null;
        }
        $nowMs = DbUtil::nowMs();
        $slot = Qr::slotOf($nowMs);
        return [
            'token' => Qr::sign(self::sessionSecret($s), $sessionId, $slot),
            'expiresAt' => Qr::slotEndsAtMs($slot),
            'serverTimeMs' => $nowMs,
        ];
    }

    // ---------- skaner ----------

    private static function attempt(int $sessionId, int $studentId, ?int $deviceId, string $result, ?string $ip): void
    {
        DbUtil::insert('qr_scan_attempts', ['session_id' => $sessionId, 'student_id' => $studentId, 'device_id' => $deviceId, 'result' => $result, 'ip' => $ip]);
    }

    public static function scan(object $user, int $sessionId, string $qrToken, int $deviceId, ?string $ip): array
    {
        $session = DB::table('lesson_sessions')->where('id', $sessionId)->where('center_id', $user->center_id)->first();
        if (!$session) {
            Err::fail('NOT_FOUND', 'Sessiya topilmadi', 404);
        }
        $fail = function (string $result, string $code, string $msg) use ($session, $user, $deviceId, $ip): never {
            self::attempt((int) $session->id, (int) $user->id, $deviceId, $result, $ip);
            Err::fail($code, $msg);
        };

        $rlKey = "scan:{$user->id}";
        if (RateLimiter::tooManyAttempts($rlKey, 10)) {
            $fail('RATE_LIMITED', 'RATE_LIMITED', 'Juda ko\'p urinish. Bir daqiqadan keyin qayta urining');
        }
        RateLimiter::hit($rlKey, 60);

        $lesson = DB::table('lessons')->where('id', $session->lesson_id)->first();
        $nowMs = DbUtil::nowMs();
        $plannedEnd = DbUtil::ts($session->planned_end_at);
        if ($session->status !== 'LIVE' || $plannedEnd->getTimestamp() * 1000 <= $nowMs) {
            $fail('SESSION_NOT_LIVE', 'SESSION_NOT_LIVE', 'Dars faol emas');
        }
        $q = Qr::verify(self::sessionSecret($session), $qrToken, $nowMs);
        if (!$q['ok'] || $q['sessionId'] !== (int) $session->id) {
            $reason = $q['ok'] ? 'BAD_SIGNATURE' : $q['reason'];
            $fail($reason, $reason === 'EXPIRED' ? 'QR_EXPIRED' : 'QR_INVALID', 'QR kod eskirgan yoki noto\'g\'ri. Yangi kodni skaner qiling');
        }
        $member = DB::table('group_student')->where('group_id', $lesson->group_id)->where('student_id', $user->id)->whereNull('left_at')->exists();
        if (!$member) {
            $fail('NOT_IN_GROUP', 'NOT_IN_GROUP', 'Siz bu guruhga tegishli emassiz');
        }
        $device = DB::table('devices')->where('id', $deviceId)->where('user_id', $user->id)->whereNull('revoked_at')->first();
        if (!$device) {
            $fail('DEVICE_INVALID', 'DEVICE_INVALID', 'Qurilma ro\'yxatdan o\'tmagan');
        }

        $settings = Settings::forCenter((int) $user->center_id);
        $remainingMs = $plannedEnd->getTimestamp() * 1000 - $nowMs;
        $hardCapMs = min((int) $settings['lock_hard_cap_min'] * 60_000, $remainingMs + (int) $settings['lock_grace_min'] * 60_000);

        $lock = DB::transaction(function () use ($user, $session, $device, $plannedEnd, $hardCapMs, $nowMs) {
            $other = DB::table('lock_sessions')->where('student_id', $user->id)->whereIn('status', ['PENDING', 'LOCKED'])
                ->where('session_id', '!=', $session->id)->lockForUpdate()->exists();
            $existing = DB::table('lock_sessions')->where('session_id', $session->id)->where('student_id', $user->id)->lockForUpdate()->first();
            if ($other || ($existing && ($existing->status === 'UNLOCKED' || ((int) $existing->device_id !== (int) $device->id && $existing->status !== 'FAILED')))) {
                return null; // urinish logi tranzaksiyadan tashqarida yoziladi (rollback uni yo'qotmasligi uchun)
            }
            $data = [
                'device_id' => $device->id, 'status' => 'PENDING', 'enforcement_mode' => $device->enforcement_mode,
                'created_at' => DbUtil::nowStr(), // PENDING 30s taymeri qayta skanerda ham yangidan boshlanadi
                'planned_unlock_at' => $plannedEnd->format('Y-m-d H:i:s'),
                'hard_cap_unlock_at' => DbUtil::ts(gmdate('Y-m-d H:i:s', intdiv($nowMs, 1000)))->addMilliseconds($hardCapMs)->format('Y-m-d H:i:s'),
            ];
            if ($existing) {
                DB::table('lock_sessions')->where('id', $existing->id)->update($data);
                return DB::table('lock_sessions')->where('id', $existing->id)->first();
            }
            $id = DbUtil::insert('lock_sessions', $data + [
                'session_id' => $session->id, 'student_id' => $user->id, 'override_secret' => LockService::newOverrideSecret(),
            ]);
            return DB::table('lock_sessions')->where('id', $id)->first();
        });
        if (!$lock) {
            $fail('ALREADY_LOCKED', 'ALREADY_LOCKED', 'Siz allaqachon skaner qilgansiz yoki lock yakunlangan');
        }

        $late = DbUtil::now()->gt(DbUtil::ts($lesson->planned_start_at)->addMinutes((int) $settings['late_after_min']));
        $status = $late ? 'LATE' : 'PRESENT';
        DB::table('attendance')->upsert(
            [['lesson_id' => $lesson->id, 'student_id' => $user->id, 'status' => $status, 'source' => 'QR', 'marked_at' => DbUtil::nowStr()]],
            ['lesson_id', 'student_id'], ['status', 'source', 'marked_at'],
        );
        self::attempt((int) $session->id, (int) $user->id, (int) $device->id, 'OK', $ip);

        $opts = json_decode($session->lock_options ?? '{}', true) ?: [];
        $issued = LockService::issuePolicy($lock, $session->planned_end_at, $hardCapMs, !empty($opts['materials_during_lock']));
        return [
            'lockSessionId' => (int) $lock->id, 'attendance' => $status,
            'policy' => $issued['policy'], 'payload' => $issued['payload'], 'signature' => $issued['signature'],
        ];
    }

    // ---------- davomat ----------

    public static function setAttendance(object $user, int $lessonId, array $items): int
    {
        $lesson = self::ownLesson($user, $lessonId);
        $members = DB::table('group_student')->where('group_id', $lesson->group_id)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        $rows = [];
        foreach ($items as $i) {
            $sid = (int) ($i['studentId'] ?? 0);
            $st = $i['status'] ?? '';
            if (in_array($sid, $members, true) && in_array($st, ['PRESENT', 'ABSENT', 'LATE'], true)) {
                $rows[] = ['lesson_id' => $lessonId, 'student_id' => $sid, 'status' => $st, 'source' => 'MANUAL',
                    'marked_by' => $user->id, 'marked_at' => DbUtil::nowStr(), 'note' => $i['note'] ?? null];
            }
        }
        if ($rows) {
            DB::table('attendance')->upsert($rows, ['lesson_id', 'student_id'], ['status', 'source', 'marked_by', 'marked_at', 'note']);
        }
        return count($rows);
    }

    // ---------- yakunlash ----------

    public static function endSession(int $sessionId, ?object $actor, string $reason): array
    {
        $session = DB::table('lesson_sessions')->where('id', $sessionId)->first();
        abort_if(!$session, 404);
        if ($actor) {
            abort_if((int) $session->center_id !== (int) $actor->center_id, 404);
            abort_if($actor->role === 'TEACHER' && (int) $session->teacher_id !== (int) $actor->id, 403);
        }
        $claimed = DB::table('lesson_sessions')->where('id', $sessionId)->where('status', 'LIVE')->update([
            'status' => 'ENDED', 'ended_at' => DbUtil::nowStr(), 'ended_by' => $actor?->id, 'end_reason' => $reason,
        ]);
        if ($claimed === 0) {
            return ['ended' => false];
        }
        $lesson = DB::table('lessons')->where('id', $session->lesson_id)->first();
        DB::table('lessons')->where('id', $lesson->id)->update(['status' => 'ENDED']);
        $opened = LockService::unlockAll($sessionId, 'LESSON_ENDED');

        // Skaner qilmagan / belgilanmaganlar => ABSENT
        $members = DB::table('group_student')->where('group_id', $lesson->group_id)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        $marked = DB::table('attendance')->where('lesson_id', $lesson->id)->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        $absent = array_values(array_diff($members, $marked));
        foreach ($absent as $sid) {
            DB::table('attendance')->insertOrIgnore([[ 'lesson_id' => $lesson->id, 'student_id' => $sid, 'status' => 'ABSENT', 'source' => 'SYSTEM', 'marked_at' => DbUtil::nowStr() ]]);
            $name = DB::table('users')->where('id', $sid)->value('full_name');
            Notifier::notifyMany(Access::parentIds($sid), 'CHILD_ABSENT', 'Darsga kelmadi', "{$name} bugungi darsga kelmadi.", ['studentId' => $sid, 'lessonId' => (int) $lesson->id]);
        }
        Notifier::push(array_map(fn ($l) => (int) $l->student_id, $opened), ['type' => 'LESSON_ENDED', 'sessionId' => $sessionId]);
        return ['ended' => true, 'unlocked' => count($opened)];
    }

    // ---------- monitor ----------

    public static function monitor(object $user, int $sessionId): array
    {
        $session = self::ownSession($user, $sessionId);
        self::housekeepingThrottled();
        $session = DB::table('lesson_sessions')->where('id', $sessionId)->first();
        $lesson = DB::table('lessons')->where('id', $session->lesson_id)->first();
        $members = DB::table('group_student as gs')->join('users as u', 'u.id', '=', 'gs.student_id')
            ->where('gs.group_id', $lesson->group_id)->whereNull('gs.left_at')->orderBy('u.full_name')->get(['u.id', 'u.full_name']);
        $locks = DB::table('lock_sessions')->where('session_id', $sessionId)->get()->keyBy('student_id');
        $att = DB::table('attendance')->where('lesson_id', $lesson->id)->get()->keyBy('student_id');
        return [
            'session' => ['id' => (int) $session->id, 'status' => $session->status, 'lessonId' => (int) $lesson->id,
                'startedAt' => DbUtil::iso($session->started_at), 'plannedEndAt' => DbUtil::iso($session->planned_end_at),
                'serverTimeMs' => DbUtil::nowMs()],
            'students' => $members->map(function ($m) use ($locks, $att) {
                $l = $locks->get($m->id);
                return [
                    'studentId' => (int) $m->id, 'fullName' => $m->full_name,
                    'attendance' => $att->get($m->id)->status ?? null,
                    'lockId' => $l ? (int) $l->id : null, 'lockStatus' => $l->status ?? null,
                    'enforcementMode' => $l->enforcement_mode ?? null, 'tamperCount' => $l ? (int) $l->tamper_count : 0,
                    'lastHeartbeatAt' => $l ? DbUtil::iso($l->last_heartbeat_at) : null,
                ];
            })->values()->all(),
        ];
    }

    // ---------- fon vazifalar (cron + "lazy" chaqiruv) ----------

    /** Har so'rovda DB'ni urmaslik uchun 5 soniyada bir marta. */
    public static function housekeepingThrottled(): void
    {
        if (Cache::add('housekeeping:lock', 1, 5)) {
            self::housekeeping();
        }
    }

    public static function housekeeping(): void
    {
        $now = DbUtil::nowStr();
        // 1) Vaqti tugagan sessiyalar avtomatik yakunlanadi
        foreach (DB::table('lesson_sessions')->where('status', 'LIVE')->where('planned_end_at', '<=', $now)->pluck('id') as $sid) {
            self::endSession((int) $sid, null, 'AUTO_SCHEDULE');
        }
        // 2) Ack kelmagan lock'lar (30s) => FAILED
        DB::table('lock_sessions')->where('status', 'PENDING')
            ->where('created_at', '<', DbUtil::now()->subSeconds(30)->format('Y-m-d H:i:s'))->update(['status' => 'FAILED']);
        // 3) Hard cap o'tgan lock'lar server tomonda yopiladi
        foreach (DB::table('lock_sessions')->where('status', 'LOCKED')->where('hard_cap_unlock_at', '<=', $now)->get() as $l) {
            LockService::finish($l, 'TIMER_FAILSAFE');
        }
    }
}
