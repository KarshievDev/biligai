<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use App\Support\Fmt;
use Illuminate\Support\Facades\DB;

/** O'qituvchi guruh, ish reja, baho va uyga vazifa amallari (API va veb uchun umumiy). */
final class TeachingService
{
    public static function groups(object $user): array
    {
        $q = DB::table('groups as g')
            ->join('subjects as s', 's.id', '=', 'g.subject_id')
            ->where('g.center_id', $user->center_id)
            ->whereNull('g.deleted_at')
            ->selectRaw('g.id, g.name, s.name subject, (SELECT COUNT(*) FROM group_student gs WHERE gs.group_id = g.id AND gs.left_at IS NULL) students')
            ->orderBy('g.name');
        if ($user->role === 'TEACHER') {
            $q->where('g.teacher_id', $user->id);
        }
        return $q->get()->map(fn ($g) => [
            'id' => (int) $g->id,
            'name' => $g->name,
            'subject' => $g->subject,
            'studentsCount' => (int) $g->students,
        ])->all();
    }

    public static function groupDetail(object $user, int $groupId): array
    {
        $g = Access::teacherGroup($user, $groupId);
        $subject = DB::table('subjects')->where('id', $g->subject_id)->value('name');
        $students = DB::table('group_student as gs')
            ->join('users as u', 'u.id', '=', 'gs.student_id')
            ->where('gs.group_id', $groupId)
            ->whereNull('gs.left_at')
            ->orderBy('u.full_name')
            ->get(['u.id', 'u.full_name', 'u.phone']);

        $att = DB::table('attendance as a')
            ->join('lessons as l', 'l.id', '=', 'a.lesson_id')
            ->where('l.group_id', $groupId)
            ->selectRaw('a.status, COUNT(*) n')
            ->groupBy('a.status')
            ->pluck('n', 'status');
        $attTotal = (int) $att->sum();
        $attPercent = $attTotal ? (int) round((((int) ($att['PRESENT'] ?? 0)) + ((int) ($att['LATE'] ?? 0))) / $attTotal * 100) : null;

        $avgRaw = DB::table('grades')->where('group_id', $groupId)->selectRaw('AVG(score / max_score) a')->value('a');
        $avgPercent = $avgRaw === null ? null : (int) round((float) $avgRaw * 100);

        $topics = DB::table('syllabus_topics')->where('group_id', $groupId)->orderBy('order_no')->get();
        $names = $students->pluck('full_name', 'id');

        $grades = DB::table('grades')->where('group_id', $groupId)->orderByDesc('graded_at')->limit(200)->get();
        $homeworks = DB::table('homeworks')->where('group_id', $groupId)->orderByDesc('due_at')->limit(100)->get();
        $hwIds = $homeworks->pluck('id')->all();
        $subs = DB::table('homework_submissions as s')
            ->join('homeworks as h', 'h.id', '=', 's.homework_id')
            ->whereIn('s.homework_id', $hwIds ?: [0])
            ->orderByDesc('s.submitted_at')
            ->get(['s.*', 'h.max_score'])
            ->groupBy('homework_id');

        return [
            'group' => ['id' => (int) $g->id, 'name' => $g->name, 'subject' => $subject],
            'stats' => ['averagePercent' => $avgPercent, 'attendancePercent' => $attPercent],
            'students' => $students->map(fn ($s) => ['id' => (int) $s->id, 'fullName' => $s->full_name, 'phone' => $s->phone])->all(),
            'topics' => $topics->map(fn ($t) => [
                'id' => (int) $t->id, 'orderNo' => (int) $t->order_no, 'title' => $t->title,
                'description' => $t->description, 'status' => $t->status, 'doneAt' => DbUtil::iso($t->done_at),
            ])->all(),
            'grades' => $grades->map(fn ($gr) => [
                'id' => (int) $gr->id, 'studentId' => (int) $gr->student_id, 'studentName' => $names->get($gr->student_id) ?? 'O\'quvchi',
                'kind' => $gr->kind, 'score' => (float) $gr->score, 'maxScore' => (float) $gr->max_score,
                'comment' => $gr->comment, 'gradedAt' => DbUtil::iso($gr->graded_at),
            ])->all(),
            'homeworks' => $homeworks->map(function ($h) use ($subs, $names) {
                $hwSubs = ($subs->get($h->id) ?? collect())->map(fn ($s) => [
                    'id' => (int) $s->id, 'studentId' => (int) $s->student_id,
                    'studentName' => $names->get($s->student_id) ?? 'O\'quvchi',
                    'text' => $s->text, 'fileIds' => json_decode($s->file_ids ?? '[]', true) ?: [],
                    'status' => $s->status, 'maxScore' => (float) $s->max_score,
                    'submittedAt' => DbUtil::iso($s->submitted_at),
                ])->all();
                return [
                    'id' => (int) $h->id, 'title' => $h->title, 'description' => $h->description, 'kind' => $h->kind,
                    'dueAt' => DbUtil::iso($h->due_at), 'maxScore' => (float) $h->max_score, 'submissions' => $hwSubs,
                ];
            })->all(),
        ];
    }

    public static function addTopic(object $user, int $groupId, string $title, ?string $description): array
    {
        Access::teacherGroup($user, $groupId);
        $next = (int) DB::table('syllabus_topics')->where('group_id', $groupId)->max('order_no') + 1;
        $id = DbUtil::insert('syllabus_topics', [
            'group_id' => $groupId, 'order_no' => $next, 'title' => $title, 'description' => $description,
        ]);
        return ['id' => $id, 'orderNo' => $next, 'title' => $title, 'description' => $description, 'status' => 'PLANNED'];
    }

    public static function setTopicStatus(object $user, int $groupId, int $topicId, string $status): void
    {
        Access::teacherGroup($user, $groupId);
        $n = DB::table('syllabus_topics')->where('id', $topicId)->where('group_id', $groupId)
            ->update(['status' => $status, 'done_at' => $status === 'DONE' ? DbUtil::nowStr() : null]);
        if (!$n) {
            Err::fail('NOT_FOUND', 'Mavzu topilmadi', 404);
        }
    }

    public static function notifyGrade(int $studentId, float $score, float $max, string $kind): void
    {
        $name = DB::table('users')->where('id', $studentId)->value('full_name');
        $pct = $max > 0 ? $score / $max * 100 : 0;
        $text = "{$name}: {$score}/{$max} ({$kind})";
        Notifier::notify($studentId, 'GRADE_NEW', 'Yangi baho', $text);
        if ($pct < 50 || $pct >= 90) {
            Notifier::notifyMany(
                Access::parentIds($studentId),
                'GRADE_NEW',
                $pct < 50 ? 'Past baho' : "A'lo baho",
                $text,
                ['studentId' => $studentId]
            );
        }
    }

    public static function addGrade(object $user, int $groupId, int $studentId, string $kind, float $score, float $maxScore, ?string $comment): array
    {
        $g = Access::teacherGroup($user, $groupId);
        if ($score > $maxScore) {
            Err::fail('BAD_SCORE', 'Ball maksimaldan oshmasligi kerak');
        }
        $member = DB::table('group_student')->where('group_id', $groupId)->where('student_id', $studentId)->whereNull('left_at')->exists();
        if (!$member) {
            Err::fail('NOT_IN_GROUP', "O'quvchi bu guruhda emas");
        }
        $id = DbUtil::insert('grades', [
            'center_id' => $g->center_id, 'student_id' => $studentId, 'group_id' => $groupId,
            'kind' => $kind, 'score' => $score, 'max_score' => $maxScore, 'comment' => $comment,
            'graded_by' => $user->id, 'graded_at' => DbUtil::nowStr(),
        ]);
        self::notifyGrade($studentId, $score, $maxScore, $kind);
        return ['id' => $id];
    }

    /** @param int[] $studentIds */
    public static function addHomework(object $user, int $groupId, string $title, ?string $description, string $kind, string $dueAt, float $maxScore, array $studentIds = []): array
    {
        $g = Access::teacherGroup($user, $groupId);
        $valid = $studentIds
            ? DB::table('group_student')->where('group_id', $groupId)->whereNull('left_at')->whereIn('student_id', $studentIds)->pluck('student_id')->map(fn ($v) => (int) $v)->all()
            : [];
        $hid = DbUtil::insert('homeworks', [
            'center_id' => $g->center_id, 'group_id' => $groupId, 'teacher_id' => $user->id,
            'title' => $title, 'description' => $description, 'kind' => $kind,
            'due_at' => Fmt::localToUtc($dueAt), 'max_score' => $maxScore,
            'assign_mode' => $valid ? 'INDIVIDUAL' : 'GROUP', 'file_ids' => '[]', 'published_at' => DbUtil::nowStr(),
        ]);
        foreach ($valid as $sid) {
            DB::table('homework_targets')->insert(['homework_id' => $hid, 'student_id' => $sid]);
        }
        $targets = $valid ?: DB::table('group_student')->where('group_id', $groupId)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        Notifier::notifyMany($targets, 'HOMEWORK_NEW', 'Yangi uyga vazifa', $title, ['homeworkId' => $hid]);
        return ['id' => $hid];
    }

    public static function gradeSubmission(object $user, int $submissionId, float $score, ?string $comment): array
    {
        $s = DB::table('homework_submissions as s')
            ->join('homeworks as h', 'h.id', '=', 's.homework_id')
            ->where('s.id', $submissionId)
            ->first(['s.*', 'h.group_id', 'h.max_score', 'h.center_id']);
        if (!$s) {
            Err::fail('NOT_FOUND', 'Topshiriq topilmadi', 404);
        }
        $g = Access::teacherGroup($user, (int) $s->group_id);
        if ($score > (float) $s->max_score) {
            Err::fail('BAD_SCORE', 'Ball maksimaldan oshmasligi kerak');
        }
        $gradeId = DB::transaction(function () use ($s, $score, $comment, $g, $user) {
            DB::table('homework_submissions')->where('id', $s->id)->update(['status' => 'GRADED']);
            return DbUtil::insert('grades', [
                'center_id' => $g->center_id, 'student_id' => $s->student_id, 'group_id' => $g->id,
                'kind' => 'HOMEWORK', 'score' => $score, 'max_score' => $s->max_score,
                'comment' => $comment, 'submission_id' => $s->id,
                'graded_by' => $user->id, 'graded_at' => DbUtil::nowStr(),
            ]);
        });
        self::notifyGrade((int) $s->student_id, $score, (float) $s->max_score, 'HOMEWORK');
        return ['id' => $gradeId];
    }
}
