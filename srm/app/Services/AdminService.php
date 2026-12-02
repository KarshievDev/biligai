<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use App\Support\Fmt;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Admin markaz boshqaruvi (mobil API va kerakli joylarda qayta foydalanish uchun). */
final class AdminService
{
    public static function dashboard(int $centerId): array
    {
        $counts = DB::table('users')->where('center_id', $centerId)->whereNull('deleted_at')
            ->selectRaw('role, COUNT(*) n')->groupBy('role')->pluck('n', 'role');
        return [
            'counts' => [
                'ADMIN' => (int) ($counts['ADMIN'] ?? 0),
                'TEACHER' => (int) ($counts['TEACHER'] ?? 0),
                'STUDENT' => (int) ($counts['STUDENT'] ?? 0),
                'PARENT' => (int) ($counts['PARENT'] ?? 0),
            ],
            'groupsCount' => DB::table('groups')->where('center_id', $centerId)->whereNull('deleted_at')->count(),
            'liveSessionsCount' => DB::table('lesson_sessions')->where('center_id', $centerId)->where('status', 'LIVE')->count(),
            'devicesCount' => DB::table('devices as d')->join('users as u', 'u.id', '=', 'd.user_id')
                ->where('u.center_id', $centerId)->whereNull('d.revoked_at')->count(),
        ];
    }

    public static function users(int $centerId, ?string $role = null, ?string $search = null): array
    {
        $q = DB::table('users')->where('center_id', $centerId)->whereNull('deleted_at')->orderBy('full_name')->limit(300);
        if ($role) {
            $q->where('role', $role);
        }
        if ($search = trim((string) $search)) {
            $q->where(fn ($w) => $w->where('full_name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
        }
        $users = $q->get();
        $links = DB::table('parent_student as p')
            ->join('users as u', 'u.id', '=', 'p.parent_id')
            ->whereIn('p.student_id', $users->where('role', 'STUDENT')->pluck('id')->all() ?: [0])
            ->get(['p.student_id', 'u.id as parent_id', 'u.full_name', 'p.relation'])
            ->groupBy('student_id');

        return $users->map(fn ($u) => [
            'id' => (int) $u->id,
            'role' => $u->role,
            'fullName' => $u->full_name,
            'phone' => $u->phone,
            'status' => $u->status,
            'studentCode' => $u->student_code,
            'parents' => ($links->get($u->id) ?? collect())->map(fn ($l) => [
                'id' => (int) $l->parent_id, 'fullName' => $l->full_name, 'relation' => $l->relation,
            ])->all(),
        ])->all();
    }

    public static function createUser(int $centerId, array $data): array
    {
        $phone = DbUtil::normalizePhone($data['phone']);
        if (!preg_match('/^\+\d{9,15}$/', $phone)) {
            Err::fail('BAD_PHONE', "Telefon raqami noto'g'ri");
        }
        if (AccountService::phoneTaken($phone, $centerId)) {
            Err::fail('PHONE_TAKEN', 'Bu telefon shu markazda allaqachon bor');
        }
        if ($data['role'] === 'STUDENT') {
            BillingService::assertCanAddStudent($centerId);
        }
        $id = DbUtil::insert('users', [
            'center_id' => $centerId,
            'role' => $data['role'],
            'full_name' => $data['fullName'],
            'phone' => $phone,
            'password' => Hash::make($data['password']),
            'password_enc' => $data['role'] !== 'ADMIN' ? Crypt::encryptString($data['password']) : null,
            'student_code' => $data['role'] === 'STUDENT' ? ($data['studentCode'] ?? null) : null,
            'updated_at' => DbUtil::nowStr(),
        ]);
        return ['id' => $id, 'role' => $data['role'], 'fullName' => $data['fullName'], 'phone' => $phone, 'status' => 'ACTIVE'];
    }

    public static function toggleUser(int $centerId, int $actorId, int $targetId): array
    {
        $u = DB::table('users')->where('id', $targetId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$u || (int) $u->id === $actorId) {
            Err::fail('NOT_FOUND', 'Foydalanuvchi topilmadi', 404);
        }
        $next = $u->status === 'ACTIVE' ? 'BLOCKED' : 'ACTIVE';
        DB::table('users')->where('id', $targetId)->update(['status' => $next, 'updated_at' => DbUtil::nowStr()]);
        if ($next === 'BLOCKED') {
            DB::table('api_tokens')->where('user_id', $targetId)->delete();
        }
        return ['id' => $targetId, 'status' => $next];
    }

    public static function resetPassword(int $centerId, int $actorId, int $targetId, string $password): void
    {
        $u = DB::table('users')->where('id', $targetId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$u || in_array($u->role, ['ADMIN', 'DIRECTOR'], true)) {
            Err::fail('NOT_FOUND', 'Foydalanuvchi topilmadi', 404);
        }
        DB::table('users')->where('id', $targetId)->update([
            'password' => Hash::make($password),
            'password_enc' => Crypt::encryptString($password),
            'updated_at' => DbUtil::nowStr(),
        ]);
        DbUtil::audit($centerId, $actorId, 'PASSWORD_RESET', 'User', $targetId);
    }

    public static function linkParent(int $centerId, int $studentId, int $parentId, string $relation): void
    {
        $ok = DB::table('users')->where('id', $studentId)->where('center_id', $centerId)->where('role', 'STUDENT')->exists()
            && DB::table('users')->where('id', $parentId)->where('center_id', $centerId)->where('role', 'PARENT')->exists();
        if (!$ok) {
            Err::fail('NOT_FOUND', "O'quvchi yoki ota-ona topilmadi", 404);
        }
        DB::table('parent_student')->upsert(
            [['parent_id' => $parentId, 'student_id' => $studentId, 'relation' => $relation, 'is_primary' => false, 'can_approve_contacts' => true]],
            ['parent_id', 'student_id'],
            ['relation']
        );
    }

    public static function catalog(int $centerId): array
    {
        return [
            'subjects' => DB::table('subjects')->where('center_id', $centerId)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->name])->all(),
            'rooms' => DB::table('rooms')->where('center_id', $centerId)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name])->all(),
        ];
    }

    public static function groups(int $centerId): array
    {
        return DB::table('groups as g')
            ->join('subjects as s', 's.id', '=', 'g.subject_id')
            ->join('users as t', 't.id', '=', 'g.teacher_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'g.room_id')
            ->where('g.center_id', $centerId)->whereNull('g.deleted_at')
            ->selectRaw('g.id, g.name, s.name subject, t.full_name teacher, r.name room, (SELECT COUNT(*) FROM group_student gs WHERE gs.group_id = g.id AND gs.left_at IS NULL) students')
            ->orderBy('g.name')
            ->get()
            ->map(fn ($g) => [
                'id' => (int) $g->id, 'name' => $g->name, 'subject' => $g->subject,
                'teacher' => $g->teacher, 'room' => $g->room, 'studentsCount' => (int) $g->students,
            ])->all();
    }

    public static function createGroup(int $centerId, array $data): array
    {
        $ok = DB::table('subjects')->where('id', $data['subjectId'])->where('center_id', $centerId)->exists()
            && DB::table('users')->where('id', $data['teacherId'])->where('center_id', $centerId)->where('role', 'TEACHER')->exists();
        if (!$ok) {
            Err::fail('BAD_INPUT', "Fan yoki o'qituvchi noto'g'ri");
        }
        $id = DbUtil::insert('groups', [
            'center_id' => $centerId, 'name' => $data['name'], 'subject_id' => $data['subjectId'],
            'teacher_id' => $data['teacherId'], 'room_id' => $data['roomId'] ?? null,
        ]);
        return ['id' => $id];
    }

    public static function groupDetail(int $centerId, int $groupId): array
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$g) {
            Err::fail('NOT_FOUND', 'Guruh topilmadi', 404);
        }
        return [
            'group' => ['id' => (int) $g->id, 'name' => $g->name],
            'memberIds' => DB::table('group_student')->where('group_id', $groupId)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all(),
            'slots' => DB::table('schedule_slots')->where('group_id', $groupId)->orderBy('weekday')->orderBy('start_time')->get()
                ->map(fn ($s) => [
                    'id' => (int) $s->id, 'weekday' => (int) $s->weekday,
                    'startTime' => $s->start_time, 'endTime' => $s->end_time, 'validFrom' => $s->valid_from,
                ])->all(),
            'lessons' => DB::table('lessons')->where('group_id', $groupId)->orderByDesc('planned_start_at')->limit(50)->get()
                ->map(fn ($l) => [
                    'id' => (int) $l->id, 'status' => $l->status,
                    'plannedStartAt' => DbUtil::iso($l->planned_start_at), 'plannedEndAt' => DbUtil::iso($l->planned_end_at),
                ])->all(),
        ];
    }

    /** @param int[] $studentIds */
    public static function syncGroupStudents(int $centerId, int $groupId, array $studentIds): int
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$g) {
            Err::fail('NOT_FOUND', 'Guruh topilmadi', 404);
        }
        $valid = DB::table('users')->where('center_id', $centerId)->where('role', 'STUDENT')->whereIn('id', $studentIds ?: [0])->pluck('id')->map(fn ($v) => (int) $v)->all();
        DB::transaction(function () use ($groupId, $valid) {
            DB::table('group_student')->where('group_id', $groupId)->whereNull('left_at')->whereNotIn('student_id', $valid ?: [0])->update(['left_at' => DbUtil::nowStr()]);
            foreach ($valid as $sid) {
                DB::table('group_student')->upsert([['group_id' => $groupId, 'student_id' => $sid, 'joined_at' => DbUtil::nowStr(), 'left_at' => null]], ['group_id', 'student_id'], ['left_at']);
            }
        });
        return count($valid);
    }

    public static function addSlot(int $centerId, int $groupId, array $data): array
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$g) {
            Err::fail('NOT_FOUND', 'Guruh topilmadi', 404);
        }
        if ($data['startTime'] >= $data['endTime']) {
            Err::fail('BAD_TIME', "Tugash vaqti boshlanishdan keyin bo'lishi kerak");
        }
        $id = DbUtil::insert('schedule_slots', [
            'group_id' => $groupId, 'weekday' => $data['weekday'],
            'start_time' => $data['startTime'], 'end_time' => $data['endTime'], 'valid_from' => $data['validFrom'],
        ]);
        return ['id' => $id];
    }

    public static function generateLessons(int $centerId, int $groupId, string $fromDate, string $toDate): int
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$g) {
            Err::fail('NOT_FOUND', 'Guruh topilmadi', 404);
        }
        $tz = Settings::timezone($centerId);
        $from = Carbon::parse($fromDate, $tz)->startOfDay();
        $to = Carbon::parse($toDate, $tz)->endOfDay();
        if ($from->diffInDays($to) > 120) {
            Err::fail('RANGE_TOO_LARGE', 'Oraliq 120 kundan oshmasin');
        }
        $slots = DB::table('schedule_slots')->where('group_id', $groupId)->get();
        $rows = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            foreach ($slots as $s) {
                if ((int) $s->weekday !== $day->dayOfWeekIso) {
                    continue;
                }
                $ds = $day->format('Y-m-d');
                if ($ds < $s->valid_from || ($s->valid_to && $ds > $s->valid_to)) {
                    continue;
                }
                [$sh, $sm] = array_map('intval', explode(':', $s->start_time));
                [$eh, $em] = array_map('intval', explode(':', $s->end_time));
                $rows[] = [
                    'center_id' => $g->center_id, 'group_id' => $groupId, 'slot_id' => $s->id, 'teacher_id' => $g->teacher_id, 'room_id' => $s->room_id ?? $g->room_id,
                    'planned_start_at' => $day->copy()->setTime($sh, $sm)->utc()->format('Y-m-d H:i:s'),
                    'planned_end_at' => $day->copy()->setTime($eh, $em)->utc()->format('Y-m-d H:i:s'),
                    'created_at' => DbUtil::nowStr(),
                ];
            }
        }
        return $rows ? DB::table('lessons')->insertOrIgnore($rows) : 0;
    }

    public static function exams(int $centerId): array
    {
        return DB::table('exams as e')->join('groups as g', 'g.id', '=', 'e.group_id')
            ->where('e.center_id', $centerId)->orderBy('e.scheduled_at')
            ->get(['e.*', 'g.name as group_name'])
            ->map(fn ($e) => [
                'id' => (int) $e->id, 'groupId' => (int) $e->group_id, 'groupName' => $e->group_name,
                'title' => $e->title, 'topics' => $e->topics,
                'scheduledAt' => DbUtil::iso($e->scheduled_at), 'durationMin' => (int) $e->duration_min,
            ])->all();
    }

    public static function createExam(int $centerId, array $data): array
    {
        $g = DB::table('groups')->where('id', $data['groupId'])->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$g) {
            Err::fail('NOT_FOUND', 'Guruh topilmadi', 404);
        }
        $id = DbUtil::insert('exams', [
            'center_id' => $centerId, 'group_id' => $g->id, 'subject_id' => $g->subject_id,
            'title' => $data['title'], 'topics' => $data['topics'] ?? null,
            'scheduled_at' => Fmt::localToUtc($data['scheduledAt']), 'duration_min' => $data['durationMin'],
        ]);
        return ['id' => $id];
    }

    public static function devices(int $centerId): array
    {
        return DB::table('devices as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('u.center_id', $centerId)->whereNull('d.revoked_at')
            ->orderByDesc('d.last_seen_at')->limit(300)
            ->get(['d.id', 'd.platform', 'd.model', 'd.os_version', 'd.enforcement_mode', 'd.last_seen_at', 'u.id as user_id', 'u.full_name', 'u.role'])
            ->map(fn ($d) => [
                'id' => (int) $d->id, 'userId' => (int) $d->user_id, 'userName' => $d->full_name, 'userRole' => $d->role,
                'platform' => $d->platform, 'model' => $d->model, 'osVersion' => $d->os_version,
                'enforcementMode' => $d->enforcement_mode, 'lastSeenAt' => DbUtil::iso($d->last_seen_at),
            ])->all();
    }

    public static function auditLogs(int $centerId): array
    {
        return DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->where('a.center_id', $centerId)->orderByDesc('a.id')->limit(100)
            ->get(['a.id', 'a.action', 'a.entity_type', 'a.entity_id', 'a.created_at', 'u.full_name as actor_name'])
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'action' => $l->action, 'entityType' => $l->entity_type,
                'entityId' => (int) $l->entity_id, 'actorName' => $l->actor_name,
                'createdAt' => DbUtil::iso($l->created_at),
            ])->all();
    }
}
