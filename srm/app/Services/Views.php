<?php

namespace App\Services;

use App\Support\DbUtil;
use Illuminate\Support\Facades\DB;

/** O'quvchi va ota-ona ko'rinishlari uchun umumiy so'rovlar (API va veb ikkalasi ishlatadi). */
final class Views
{
    public static function attendancePercent(int $studentId): array
    {
        $rows = DB::table('attendance')->where('student_id', $studentId)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $total = (int) $rows->sum();
        $present = (int) ($rows['PRESENT'] ?? 0) + (int) ($rows['LATE'] ?? 0);
        return ['total' => $total, 'percent' => $total ? (int) round($present / $total * 100) : null, 'breakdown' => $rows->all()];
    }

    public static function averageGradePercent(int $studentId): ?int
    {
        $r = DB::table('grades')->where('student_id', $studentId)->selectRaw('AVG(score / max_score) a')->value('a');
        return $r === null ? null : (int) round($r * 100);
    }

    public static function dashboard(int $studentId): array
    {
        $gids = Access::groupIds($studentId);
        $now = DbUtil::nowStr();
        $dayStart = DbUtil::now()->startOfDay()->format('Y-m-d H:i:s');
        $dayEnd = DbUtil::now()->endOfDay()->format('Y-m-d H:i:s');
        $today = DB::table('lessons as l')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->whereIn('l.group_id', $gids)->whereBetween('l.planned_start_at', [$dayStart, $dayEnd])
            ->orderBy('l.planned_start_at')->get(['l.id', 'l.planned_start_at', 'l.planned_end_at', 'l.status', 'g.name as group_name']);
        $done = DB::table('homework_submissions')->where('student_id', $studentId)->pluck('homework_id')->all();
        $pending = self::homeworkQuery($studentId, $gids)->whereNotIn('h.id', $done ?: [0])->get();
        return [
            'todayLessons' => $today->map(fn ($l) => ['id' => (int) $l->id, 'group' => $l->group_name, 'status' => $l->status,
                'plannedStartAt' => DbUtil::iso($l->planned_start_at), 'plannedEndAt' => DbUtil::iso($l->planned_end_at)])->all(),
            'averageGradePercent' => self::averageGradePercent($studentId),
            'attendance' => self::attendancePercent($studentId),
            'pendingHomeworks' => $pending->map(fn ($h) => self::hw($h))->all(),
            'upcomingExams' => DB::table('exams')->whereIn('group_id', $gids)->where('scheduled_at', '>=', $now)->orderBy('scheduled_at')->limit(5)->get()
                ->map(fn ($e) => self::exam($e))->all(),
        ];
    }

    private static function homeworkQuery(int $studentId, array $gids)
    {
        return DB::table('homeworks as h')->whereIn('h.group_id', $gids ?: [0])->where(function ($q) use ($studentId) {
            $q->where('h.assign_mode', 'GROUP')->orWhereIn('h.id', DB::table('homework_targets')->where('student_id', $studentId)->select('homework_id'));
        });
    }

    private static function hw(object $h): array
    {
        return ['id' => (int) $h->id, 'title' => $h->title, 'description' => $h->description ?? null, 'kind' => $h->kind,
            'dueAt' => DbUtil::iso($h->due_at), 'maxScore' => (float) $h->max_score];
    }

    private static function exam(object $e): array
    {
        return ['id' => (int) $e->id, 'title' => $e->title, 'topics' => $e->topics, 'scheduledAt' => DbUtil::iso($e->scheduled_at), 'durationMin' => (int) $e->duration_min];
    }

    public static function schedule(int $studentId, ?string $from, ?string $to): array
    {
        $gids = Access::groupIds($studentId);
        $start = $from ? DbUtil::ts($from) : DbUtil::now();
        $end = $to ? DbUtil::ts($to) : $start->copy()->addDays(7);
        return DB::table('lessons as l')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->join('subjects as s', 's.id', '=', 'g.subject_id')->join('users as t', 't.id', '=', 'l.teacher_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'l.room_id')
            ->whereIn('l.group_id', $gids ?: [0])->where('l.planned_start_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('l.planned_start_at', '<', $end->format('Y-m-d H:i:s'))->where('l.status', '!=', 'CANCELLED')
            ->orderBy('l.planned_start_at')
            ->get(['l.id', 'l.planned_start_at', 'l.planned_end_at', 'l.status', 'g.name as group_name', 's.name as subject', 't.full_name as teacher', 'r.name as room'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'plannedStartAt' => DbUtil::iso($l->planned_start_at), 'plannedEndAt' => DbUtil::iso($l->planned_end_at),
                'status' => $l->status, 'group' => $l->group_name, 'subject' => $l->subject, 'teacher' => $l->teacher, 'room' => $l->room])->all();
    }

    public static function exams(int $studentId): array
    {
        $gids = Access::groupIds($studentId);
        $grades = DB::table('grades')->where('student_id', $studentId)->whereNotNull('exam_id')->get()->keyBy('exam_id');
        return DB::table('exams')->whereIn('group_id', $gids ?: [0])->orderBy('scheduled_at')->get()->map(function ($e) use ($grades) {
            $g = $grades->get($e->id);
            return self::exam($e) + ['result' => $g ? ['score' => (float) $g->score, 'maxScore' => (float) $g->max_score] : null];
        })->all();
    }

    public static function materials(int $studentId, ?int $groupId): array
    {
        $gids = Access::groupIds($studentId);
        $q = DB::table('materials')->where('visible_to_students', 1)->orderByDesc('published_at')->limit(200);
        $groupId && in_array($groupId, $gids, true) ? $q->where('group_id', $groupId) : $q->whereIn('group_id', $gids ?: [0]);
        return $q->get()->map(fn ($m) => ['id' => (int) $m->id, 'kind' => $m->kind, 'title' => $m->title, 'body' => $m->body,
            'fileId' => $m->file_id ? (int) $m->file_id : null, 'visibleDuringLock' => (bool) $m->visible_during_lock])->all();
    }

    public static function homeworks(int $studentId): array
    {
        $gids = Access::groupIds($studentId);
        $subs = DB::table('homework_submissions')->where('student_id', $studentId)->get()->keyBy('homework_id');
        return self::homeworkQuery($studentId, $gids)->orderByDesc('h.due_at')->limit(200)->get()->map(function ($h) use ($subs) {
            $s = $subs->get($h->id);
            return self::hw($h) + ['submission' => $s ? ['status' => $s->status, 'submittedAt' => DbUtil::iso($s->submitted_at)] : null];
        })->all();
    }

    public static function childStatus(int $studentId): array
    {
        $gids = Access::groupIds($studentId);
        $lock = DB::table('lock_sessions')->where('student_id', $studentId)->whereIn('status', ['PENDING', 'LOCKED'])->first();
        $live = DB::table('lesson_sessions as s')->join('lessons as l', 'l.id', '=', 's.lesson_id')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->where('s.status', 'LIVE')->whereIn('l.group_id', $gids ?: [0])->first(['s.planned_end_at', 'g.name as group_name']);
        $device = DB::table('devices')->where('user_id', $studentId)->whereNull('revoked_at')->orderByDesc('last_seen_at')->first();
        $online = $device && $device->last_seen_at && DbUtil::ts($device->last_seen_at)->gt(DbUtil::now()->subMinutes(2));
        return [
            'inLesson' => (bool) $live, 'lessonGroup' => $live->group_name ?? null, 'lessonPlannedEndAt' => $live ? DbUtil::iso($live->planned_end_at) : null,
            'lock' => $lock ? ['id' => (int) $lock->id, 'status' => $lock->status, 'lockedAt' => DbUtil::iso($lock->locked_at), 'plannedUnlockAt' => DbUtil::iso($lock->planned_unlock_at),
                'enforcementMode' => $lock->enforcement_mode] : null,
            'device' => $device ? ['platform' => $device->platform, 'enforcementMode' => $device->enforcement_mode, 'lastSeenAt' => DbUtil::iso($device->last_seen_at)] : null,
            'online' => (bool) $online,
        ];
    }
}
