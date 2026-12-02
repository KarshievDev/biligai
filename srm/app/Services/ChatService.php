<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Guruh chati: xabarlar, o'qilmaganlar, push. A'zolik tekshiruvi — Access::chatGroup. */
final class ChatService
{
    public const MAX_BODY = 4000;

    /** @return array<int,array> guruhlar ro'yxati: oxirgi xabar + o'qilmaganlar */
    public static function groupsFor(object $user): array
    {
        $ids = Access::chatGroupIds($user);
        if (!$ids) {
            return [];
        }
        $groups = DB::table('groups as g')->join('subjects as s', 's.id', '=', 'g.subject_id')
            ->whereIn('g.id', $ids)->orderBy('g.name')->get(['g.id', 'g.name', 's.name as subject']);
        $reads = DB::table('chat_reads')->where('user_id', $user->id)->whereIn('group_id', $ids)->pluck('last_read_id', 'group_id');
        $out = [];
        foreach ($groups as $g) {
            $last = DB::table('chat_messages as m')
                ->leftJoin('users as u', 'u.id', '=', 'm.sender_id')
                ->where('m.group_id', $g->id)
                ->orderByDesc('m.id')
                ->first(['m.*', 'u.full_name as sender_name']);
            $unread = DB::table('chat_messages')->where('group_id', $g->id)->whereNull('deleted_at')
                ->where('sender_id', '!=', $user->id)->where('id', '>', (int) ($reads[$g->id] ?? 0))->count();
            $out[] = [
                'id' => (int) $g->id, 'name' => $g->name, 'subject' => $g->subject, 'unread' => $unread,
                'members' => self::memberCount((int) $g->id),
                'last' => $last ? self::preview($last) : null,
                'lastSender' => ($last && $last->deleted_at === null) ? ((int) $last->sender_id === (int) $user->id ? 'Siz' : $last->sender_name) : null,
                'lastMine' => $last ? ((int) $last->sender_id === (int) $user->id) : false,
                'lastAt' => $last ? DbUtil::iso($last->created_at) : null,
            ];
        }
        usort($out, function (array $a, array $b) {
            if ($a['lastAt'] === $b['lastAt']) {
                return strcmp($a['name'], $b['name']);
            }
            if ($a['lastAt'] === null) return 1;
            if ($b['lastAt'] === null) return -1;
            return strcmp($b['lastAt'], $a['lastAt']);
        });
        return $out;
    }

    public static function memberCount(int $groupId): int
    {
        return 1 + (int) DB::table('group_student')->where('group_id', $groupId)->whereNull('left_at')->count();
    }

    /** @return array<int,array> */
    public static function members(object $group): array
    {
        $rows = DB::table('users')->where('id', $group->teacher_id)->get(['id', 'full_name', 'role'])
            ->concat(DB::table('group_student as gs')->join('users as u', 'u.id', '=', 'gs.student_id')
                ->where('gs.group_id', $group->id)->whereNull('gs.left_at')->whereNull('u.deleted_at')->orderBy('u.full_name')
                ->get(['u.id', 'u.full_name', 'u.role']));
        return $rows->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->full_name, 'role' => $u->role])->all();
    }

    /**
     * @param int|null $afterId  shu ID'dan keyingilar (polling)
     * @param int|null $beforeId shu ID'dan oldingilar (tarixni yuklash)
     * @return array<int,array> eski → yangi tartibida
     */
    public static function messages(int $groupId, ?int $afterId, ?int $beforeId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $q = DB::table('chat_messages as m')->join('users as u', 'u.id', '=', 'm.sender_id')
            ->leftJoin('files as f', 'f.id', '=', 'm.file_id')->where('m.group_id', $groupId)
            ->select('m.*', 'u.full_name as sender_name', 'u.role as sender_role', 'f.mime as file_mime', 'f.size_bytes as file_size', 'f.original_name as file_name');
        if ($afterId) {
            $rows = $q->where('m.id', '>', $afterId)->orderBy('m.id')->limit($limit)->get();
        } else {
            if ($beforeId) {
                $q->where('m.id', '<', $beforeId);
            }
            $rows = $q->orderByDesc('m.id')->limit($limit)->get()->reverse()->values();
        }
        return $rows->map(fn ($m) => self::out($m))->all();
    }

    private static function out(object $m): array
    {
        $deleted = $m->deleted_at !== null;
        return [
            'id' => (int) $m->id, 'groupId' => (int) $m->group_id,
            'sender' => ['id' => (int) $m->sender_id, 'name' => $m->sender_name, 'role' => $m->sender_role],
            'kind' => $deleted ? 'TEXT' : $m->kind,
            'body' => $deleted ? null : $m->body,
            'deleted' => $deleted,
            'file' => (!$deleted && $m->file_id) ? [
                'id' => (int) $m->file_id, 'name' => $m->file_name ?: ('fayl-'.$m->file_id), 'mime' => $m->file_mime, 'sizeBytes' => (int) $m->file_size,
            ] : null,
            'durationSec' => $deleted ? null : ($m->duration_sec !== null ? (int) $m->duration_sec : null),
            'createdAt' => DbUtil::iso($m->created_at),
        ];
    }

    private static function preview(object $m): string
    {
        if ($m->deleted_at !== null) {
            return 'Xabar o\'chirildi';
        }
        return match ($m->kind) {
            'IMAGE' => '📷 Rasm', 'VIDEO' => '🎬 Video', 'AUDIO' => '🎤 Ovozli xabar', 'FILE' => '📎 Fayl',
            default => Str::limit((string) $m->body, 60),
        };
    }

    /** Xabar yuborish. Matn va/yoki oldin yuklangan (purpose=CHAT) fayl. */
    public static function send(object $user, object $group, ?string $body, ?int $fileId, ?string $kindHint, ?int $durationSec): array
    {
        $body = $body !== null ? trim($body) : null;
        if ($body === '') {
            $body = null;
        }
        if ($body !== null && mb_strlen($body) > self::MAX_BODY) {
            Err::fail('TOO_LONG', 'Xabar juda uzun (maks '.self::MAX_BODY.' belgi)');
        }
        if ($body === null && !$fileId) {
            Err::fail('EMPTY', 'Xabar bo\'sh');
        }

        $kind = 'TEXT';
        if ($fileId) {
            $f = DB::table('files')->where('id', $fileId)->where('center_id', $user->center_id)->where('owner_id', $user->id)->where('purpose', 'CHAT')->first();
            if (!$f) {
                Err::fail('FILE_INVALID', 'Fayl topilmadi yoki yaroqsiz', 422);
            }
            if (DB::table('chat_messages')->where('file_id', $fileId)->exists()) {
                Err::fail('FILE_USED', 'Bu fayl allaqachon yuborilgan', 422);
            }
            $kind = self::kindOf((string) $f->mime, $kindHint);
        }

        $id = DB::table('chat_messages')->insertGetId([
            'center_id' => $user->center_id, 'group_id' => $group->id, 'sender_id' => $user->id, 'kind' => $kind,
            'body' => $body, 'file_id' => $fileId ?: null,
            'duration_sec' => ($fileId && in_array($kind, ['AUDIO', 'VIDEO'], true) && $durationSec !== null) ? max(0, min(7200, $durationSec)) : null,
            'created_at' => DbUtil::nowStr(),
        ]);
        // Yuboruvchi o'z xabarini o'qigan hisoblanadi
        self::markRead((int) $user->id, (int) $group->id, $id);

        $msg = self::messages((int) $group->id, $id - 1, null, 1)[0];
        self::pushToOthers($user, $group, $msg);
        return $msg;
    }

    public static function kindOf(string $mime, ?string $hint): string
    {
        if (str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml') {
            return 'IMAGE';
        }
        if (str_starts_with($mime, 'audio/')) {
            return 'AUDIO';
        }
        if (str_starts_with($mime, 'video/')) {
            // Faqat audio yozilgan webm/mp4/ogg konteyneri ko'pincha video/* deb aniqlanadi — klient ko'rsatmasiga ishonamiz
            return $hint === 'AUDIO' ? 'AUDIO' : 'VIDEO';
        }
        return 'FILE';
    }

    public static function delete(object $user, object $group, int $messageId): void
    {
        $m = DB::table('chat_messages')->where('id', $messageId)->where('group_id', $group->id)->first();
        if (!$m) {
            Err::fail('NOT_FOUND', 'Xabar topilmadi', 404);
        }
        $isOwner = (int) $m->sender_id === (int) $user->id;
        if (!$isOwner && $user->role !== 'TEACHER') { // o'qituvchi (Access orqali — guruh egasi) har qanday xabarni o'chira oladi
            Err::fail('FORBIDDEN', 'Faqat o\'z xabaringizni o\'chira olasiz', 403);
        }
        DB::table('chat_messages')->where('id', $messageId)->update(['deleted_at' => DbUtil::nowStr()]);
        DbUtil::audit((int) $user->center_id, (int) $user->id, 'CHAT_MESSAGE_DELETE', 'chat_message', $messageId, ['groupId' => (int) $group->id, 'own' => $isOwner]);
    }

    public static function markRead(int $userId, int $groupId, ?int $upToId = null): void
    {
        $max = $upToId ?? (int) DB::table('chat_messages')->where('group_id', $groupId)->max('id');
        if ($max <= 0) {
            return;
        }
        $cur = DB::table('chat_reads')->where('group_id', $groupId)->where('user_id', $userId)->first();
        if (!$cur) {
            DB::table('chat_reads')->insertOrIgnore(['group_id' => $groupId, 'user_id' => $userId, 'last_read_id' => $max]);
        } elseif ((int) $cur->last_read_id < $max) {
            DB::table('chat_reads')->where('group_id', $groupId)->where('user_id', $userId)->update(['last_read_id' => $max]);
        }
    }

    /** Boshqa a'zolarga Expo push (DB bildirishnomasiz — chat spam bo'lmasin). */
    private static function pushToOthers(object $user, object $group, array $msg): void
    {
        $ids = array_values(array_filter(
            array_merge([(int) $group->teacher_id], DB::table('group_student')->where('group_id', $group->id)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all()),
            fn ($id) => $id !== (int) $user->id,
        ));
        $text = match ($msg['kind']) {
            'IMAGE' => '📷 Rasm', 'VIDEO' => '🎬 Video', 'AUDIO' => '🎤 Ovozli xabar', 'FILE' => '📎 Fayl',
            default => Str::limit((string) $msg['body'], 80),
        };
        Notifier::push($ids, ['type' => 'CHAT_MESSAGE', 'groupId' => (int) $group->id, 'messageId' => $msg['id']], $group->name, $user->full_name.': '.$text);
    }
}
