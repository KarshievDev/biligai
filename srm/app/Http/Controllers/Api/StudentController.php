<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Services\LessonService;
use App\Services\LockService;
use App\Services\Notifier;
use App\Services\Views;
use App\Support\DbUtil;
use App\Support\Err;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** O'quvchi: ko'rinishlar, uyga vazifa topshirish, whitelist kontaktlar, QR skaner va lock. */
class StudentController extends Controller
{
    public function dashboard(Request $r): JsonResponse { return response()->json(Views::dashboard((int) $r->user()->id)); }
    public function schedule(Request $r): JsonResponse { return response()->json(Views::schedule((int) $r->user()->id, $r->query('from'), $r->query('to'))); }
    public function exams(Request $r): JsonResponse { return response()->json(Views::exams((int) $r->user()->id)); }
    public function materials(Request $r): JsonResponse { return response()->json(Views::materials((int) $r->user()->id, $r->query('groupId') ? (int) $r->query('groupId') : null)); }
    public function homeworks(Request $r): JsonResponse { return response()->json(Views::homeworks((int) $r->user()->id)); }

    public function submit(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['text' => 'nullable|string|max:20000', 'fileIds' => 'nullable|array|max:10', 'fileIds.*' => 'integer']);
        $u = $r->user();
        $hw = DB::table('homeworks')->where('id', $id)->where('center_id', $u->center_id)->first();
        abort_if(!$hw, 404);
        $member = DB::table('group_student')->where('group_id', $hw->group_id)->where('student_id', $u->id)->whereNull('left_at')->exists();
        $target = $hw->assign_mode === 'GROUP' || DB::table('homework_targets')->where('homework_id', $id)->where('student_id', $u->id)->exists();
        abort_if(!$member || !$target, 403);
        if (empty($d['text']) && empty($d['fileIds'])) Err::fail('EMPTY', 'Matn yoki fayl kerak');
        // Fayllar shu o'quvchiniki bo'lishi shart
        $fids = array_values(array_map('intval', $d['fileIds'] ?? []));
        if ($fids && DB::table('files')->whereIn('id', $fids)->where('owner_id', $u->id)->where('purpose', 'SUBMISSION')->count() !== count($fids)) {
            Err::fail('BAD_FILE', 'Fayl topilmadi');
        }
        $status = DbUtil::now()->gt(DbUtil::ts($hw->due_at)) ? 'LATE' : 'SUBMITTED';
        DB::table('homework_submissions')->upsert(
            [['homework_id' => $id, 'student_id' => $u->id, 'text' => $d['text'] ?? null, 'file_ids' => DbUtil::json($fids), 'status' => $status, 'submitted_at' => DbUtil::nowStr()]],
            ['homework_id', 'student_id'], ['text', 'file_ids', 'status', 'submitted_at'],
        );
        return response()->json(['status' => $status]);
    }

    // ---- whitelist kontaktlar ----

    public static function contactOut(object $c): array
    {
        return ['id' => (int) $c->id, 'label' => $c->label, 'phone' => Crypt::decryptString($c->phone_enc), 'status' => $c->status, 'isEmergency' => (bool) $c->is_emergency];
    }

    public function contacts(Request $r): JsonResponse
    {
        return response()->json(DB::table('whitelist_contacts')->where('student_id', $r->user()->id)->where('status', '!=', 'REMOVED')->orderBy('id')->get()->map([self::class, 'contactOut'])->all());
    }

    public function addContact(Request $r): JsonResponse
    {
        $d = $r->validate(['label' => 'required|string|max:100', 'phone' => 'required|string|max:32', 'isEmergency' => 'nullable|boolean']);
        $u = $r->user();
        $phone = DbUtil::normalizePhone($d['phone']);
        if (!preg_match('/^\+\d{9,15}$/', $phone)) Err::fail('BAD_PHONE', 'Telefon raqami noto\'g\'ri');
        if (in_array(ltrim($phone, '+'), config('focus.emergency_numbers'), true)) Err::fail('EMERGENCY', 'Favqulodda raqamlar har doim ruxsat etilgan');
        $max = (int) Settings::forCenter((int) $u->center_id)['max_whitelist_contacts'];
        if (DB::table('whitelist_contacts')->where('student_id', $u->id)->whereIn('status', ['PENDING_PARENT', 'APPROVED'])->count() >= $max) {
            Err::fail('LIMIT', 'Kontaktlar soni chegaradan oshdi');
        }
        $hash = hash_hmac('sha256', $phone, (string) config('app.key'));
        $existing = DB::table('whitelist_contacts')->where('student_id', $u->id)->where('phone_hash', $hash)->first();
        if ($existing) {
            DB::table('whitelist_contacts')->where('id', $existing->id)->update(['label' => $d['label'], 'status' => 'PENDING_PARENT', 'approved_by' => null, 'approved_at' => null]);
            $id = (int) $existing->id;
        } else {
            $id = DbUtil::insert('whitelist_contacts', [
                'student_id' => $u->id, 'label' => $d['label'], 'phone_enc' => Crypt::encryptString($phone), 'phone_hash' => $hash,
                'is_emergency' => (bool) ($d['isEmergency'] ?? false), 'requested_by' => $u->id,
            ]);
        }
        Notifier::notifyMany(Access::parentIds((int) $u->id), 'CONTACT_REQUEST', 'Yangi kontakt so\'rovi',
            "{$d['label']} raqamini dars paytida ruxsat etilganlar ro'yxatiga qo'shish so'raldi.", ['contactId' => $id, 'studentId' => (int) $u->id]);
        return response()->json(self::contactOut(DB::table('whitelist_contacts')->where('id', $id)->first()));
    }

    public function removeContact(Request $r, int $id): JsonResponse
    {
        $n = DB::table('whitelist_contacts')->where('id', $id)->where('student_id', $r->user()->id)->update(['status' => 'REMOVED']);
        if (!$n) Err::fail('NOT_FOUND', 'Topilmadi', 404);
        return response()->json(['ok' => true]);
    }

    // ---- skaner va lock ----

    public function scan(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['qrToken' => 'required|string|max:200', 'deviceId' => 'required|integer']);
        return response()->json(LessonService::scan($r->user(), $id, $d['qrToken'], (int) $d['deviceId'], $r->ip()));
    }

    public function ack(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['enforcementMode' => 'required|in:'.implode(',', ['ANDROID_DEVICE_OWNER', 'ANDROID_ACCESSIBILITY', 'IOS_MDM_SINGLE_APP', 'IOS_SCREENTIME', 'NONE']), 'ok' => 'required|boolean', 'error' => 'nullable|string|max:500']);
        return response()->json(LockService::ack($r->user(), $id, $d['enforcementMode'], (bool) $d['ok'], $d['error'] ?? null));
    }

    private function eventsRule(): array
    {
        return [
            'events' => 'nullable|array|max:200', 'events.*.type' => 'required_with:events|in:'.implode(',', LockService::EVENT_TYPES),
            'events.*.payload' => 'nullable|array', 'events.*.deviceElapsedMs' => 'nullable|integer', 'events.*.deviceWallMs' => 'nullable|integer',
        ];
    }

    public function heartbeat(Request $r, int $id): JsonResponse
    {
        $d = $r->validate($this->eventsRule() + ['elapsedMs' => 'nullable|integer', 'wallMs' => 'nullable|integer']);
        return response()->json(LockService::heartbeat($r->user(), $id, $d['elapsedMs'] ?? null, $d['wallMs'] ?? null, $d['events'] ?? []));
    }

    public function events(Request $r, int $id): JsonResponse
    {
        $d = $r->validate($this->eventsRule());
        LockService::logEvents(LockService::own($r->user(), $id), $d['events'] ?? []);
        return response()->json(['ok' => true]);
    }

    public function state(Request $r, int $id): JsonResponse { return response()->json(LockService::state($r->user(), $id)); }

    public function unlockReport(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['reason' => 'required|in:TIMER_FAILSAFE,OFFLINE_CODE,DEVICE_ERROR']);
        LockService::unlockReport($r->user(), $id, $d['reason']);
        return response()->json(['ok' => true]);
    }

    public function verifyOfflineCode(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['code' => 'required|string|max:16']);
        return response()->json(LockService::verifyOfflineCode($r->user(), $id, $d['code']));
    }
}
