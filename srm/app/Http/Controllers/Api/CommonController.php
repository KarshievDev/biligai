<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Qurilmalar, bildirishnomalar, fayllar. */
class CommonController extends Controller
{
    public function registerDevice(Request $r): JsonResponse
    {
        $d = $r->validate([
            'platform' => 'required|in:ANDROID,IOS', 'deviceUid' => 'required|string|max:128',
            'model' => 'nullable|string|max:255', 'osVersion' => 'nullable|string|max:32', 'appVersion' => 'nullable|string|max:32',
            'pushToken' => 'nullable|string|max:255',
            'enforcementMode' => 'nullable|in:ANDROID_DEVICE_OWNER,ANDROID_ACCESSIBILITY,IOS_MDM_SINGLE_APP,IOS_SCREENTIME,NONE',
            'capabilities' => 'nullable|array',
        ]);
        $u = $r->user();
        $vals = [
            'model' => $d['model'] ?? null, 'os_version' => $d['osVersion'] ?? null, 'app_version' => $d['appVersion'] ?? null,
            'push_token' => $d['pushToken'] ?? null, 'enforcement_mode' => $d['enforcementMode'] ?? 'NONE',
            'capabilities' => DbUtil::json($d['capabilities'] ?? []), 'last_seen_at' => DbUtil::nowStr(), 'revoked_at' => null,
        ];
        $key = ['user_id' => $u->id, 'platform' => $d['platform'], 'device_uid' => $d['deviceUid']];
        $existing = DB::table('devices')->where($key)->first();
        if ($existing) {
            DB::table('devices')->where('id', $existing->id)->update($vals);
            $id = (int) $existing->id;
        } else {
            $id = DbUtil::insert('devices', $key + $vals);
        }
        // Bitta push token faqat bitta foydalanuvchida
        if (!empty($d['pushToken'])) {
            DB::table('devices')->where('push_token', $d['pushToken'])->where('id', '!=', $id)->update(['push_token' => null]);
        }
        return response()->json(self::deviceOut(DB::table('devices')->where('id', $id)->first()));
    }

    public function updateDevice(Request $r, int $id): JsonResponse
    {
        $d = $r->validate([
            'pushToken' => 'nullable|string|max:255', 'appVersion' => 'nullable|string|max:32',
            'enforcementMode' => 'nullable|in:ANDROID_DEVICE_OWNER,ANDROID_ACCESSIBILITY,IOS_MDM_SINGLE_APP,IOS_SCREENTIME,NONE',
            'capabilities' => 'nullable|array',
        ]);
        $upd = ['last_seen_at' => DbUtil::nowStr()];
        if (array_key_exists('pushToken', $d)) $upd['push_token'] = $d['pushToken'];
        if (array_key_exists('appVersion', $d)) $upd['app_version'] = $d['appVersion'];
        if (!empty($d['enforcementMode'])) $upd['enforcement_mode'] = $d['enforcementMode'];
        if (array_key_exists('capabilities', $d)) $upd['capabilities'] = DbUtil::json($d['capabilities']);
        $n = DB::table('devices')->where('id', $id)->where('user_id', $r->user()->id)->update($upd);
        if (!$n) Err::fail('NOT_FOUND', 'Qurilma topilmadi', 404);
        return response()->json(self::deviceOut(DB::table('devices')->where('id', $id)->first()));
    }

    private static function deviceOut(object $d): array
    {
        return ['id' => (int) $d->id, 'platform' => $d->platform, 'enforcementMode' => $d->enforcement_mode];
    }

    // ---- bildirishnomalar ----

    public function notifications(Request $r): JsonResponse
    {
        $q = DB::table('notifications')->where('user_id', $r->user()->id)->orderByDesc('id')->limit(100);
        if ($r->query('unread') === '1') $q->whereNull('read_at');
        return response()->json($q->get()->map(fn ($n) => [
            'id' => (int) $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body,
            'data' => json_decode($n->data ?? '{}', true), 'readAt' => DbUtil::iso($n->read_at), 'createdAt' => DbUtil::iso($n->created_at),
        ]));
    }

    public function readNotification(Request $r, int $id): JsonResponse
    {
        DB::table('notifications')->where('id', $id)->where('user_id', $r->user()->id)->update(['read_at' => DbUtil::nowStr()]);
        return response()->json(['ok' => true]);
    }

    public function readAll(Request $r): JsonResponse
    {
        DB::table('notifications')->where('user_id', $r->user()->id)->whereNull('read_at')->update(['read_at' => DbUtil::nowStr()]);
        return response()->json(['ok' => true]);
    }

    // ---- fayllar ----

    public function upload(Request $r): JsonResponse
    {
        $u = $r->user();
        $allowed = $u->role === 'STUDENT' ? ['SUBMISSION', 'CHAT'] : ['MATERIAL', 'HOMEWORK', 'AVATAR', 'CHAT'];
        // Chat fayllari (video/audio) kattaroq: 50 MB. Server (nginx client_max_body_size, php.ini upload_max_filesize/post_max_size) ham shuncha bo'lishi kerak.
        $max = $r->input('purpose') === 'CHAT' ? 51200 : 25600;
        $r->validate(['file' => 'required|file|max:'.$max, 'purpose' => 'required|in:'.implode(',', $allowed)]);
        if ($r->input('purpose') === 'CHAT' && !in_array($u->role, ['TEACHER', 'STUDENT'], true)) {
            Err::fail('FORBIDDEN', 'Chatga fayl yuklash mumkin emas', 403);
        }
        $f = $r->file('file');
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower($f->getClientOriginalExtension())) ?: 'bin';
        if (in_array($ext, ['php', 'phtml', 'phar', 'html', 'htm', 'js', 'exe', 'bat', 'cmd', 'sh', 'msi', 'apk'], true)) {
            Err::fail('FILE_TYPE', 'Bu turdagi faylni yuklash mumkin emas', 422);
        }
        $key = strtolower($r->input('purpose')).'/'.DbUtil::now()->format('Y/m').'/'.Str::uuid().'.'.substr($ext, 0, 8);
        $bytes = (string) file_get_contents($f->getRealPath());
        Storage::disk('local')->put($key, $bytes);
        $id = DbUtil::insert('files', [
            'center_id' => $u->center_id, 'owner_id' => $u->id, 'purpose' => $r->input('purpose'), 'object_key' => $key,
            'mime' => $f->getMimeType() ?: 'application/octet-stream', 'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'original_name' => mb_substr(preg_replace('/[\x00-\x1f\\\\\/]/u', '', (string) $f->getClientOriginalName()) ?? '', 0, 255) ?: null,
        ]);
        return response()->json(['id' => $id, 'purpose' => $r->input('purpose'), 'sizeBytes' => strlen($bytes)]);
    }

    public function download(Request $r, int $id): StreamedResponse
    {
        $u = $r->user();
        $f = DB::table('files')->where('id', $id)->where('center_id', $u->center_id)->first();
        abort_if(!$f, 404);
        abort_if($f->purpose === 'LESSON_START_PHOTO' && !in_array($u->role, ['ADMIN', 'DIRECTOR'], true) && (int) $f->owner_id !== (int) $u->id, 403);
        abort_if($f->purpose === 'SUBMISSION' && $u->role === 'STUDENT' && (int) $f->owner_id !== (int) $u->id, 403);
        abort_if($f->purpose === 'SUBMISSION' && $u->role === 'PARENT' && !in_array((int) $f->owner_id, Access::childIds((int) $u->id), true), 403);
        if ($f->purpose === 'CHAT' && (int) $f->owner_id !== (int) $u->id) {
            // Faqat shu fayl yuborilgan chat guruhining a'zolari
            $gid = DB::table('chat_messages')->where('file_id', $f->id)->whereNull('deleted_at')->value('group_id');
            abort_if(!$gid, 404);
            Access::chatGroup($u, (int) $gid);
        }
        abort_unless(Storage::disk('local')->exists($f->object_key), 404);
        $name = $f->original_name ?: 'file-'.$f->id;
        return Storage::disk('local')->download($f->object_key, $name, ['Content-Type' => $f->mime, 'X-Content-Type-Options' => 'nosniff']);
    }
}
