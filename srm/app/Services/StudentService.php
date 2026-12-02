<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** O'quvchi veb-paneli: faqat o'z ma'lumotlari (har query student_id va center_id bilan). */
final class StudentService
{
    /** @return object[] o'quvchi a'zo bo'lgan faol guruhlar */
    public static function groups(object $u): array
    {
        return DB::table('group_student as gs')->join('groups as g', 'g.id', '=', 'gs.group_id')
            ->join('subjects as s', 's.id', '=', 'g.subject_id')->join('users as t', 't.id', '=', 'g.teacher_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'g.room_id')
            ->where('gs.student_id', $u->id)->whereNull('gs.left_at')->where('g.center_id', $u->center_id)->whereNull('g.deleted_at')
            ->orderBy('g.name')->get(['g.id', 'g.name', 's.name as subject', 't.full_name as teacher', 'r.name as room'])->all();
    }

    private static function groupIds(object $u): array
    {
        return array_map(fn ($g) => (int) $g->id, self::groups($u)) ?: [0];
    }

    /** Haftalik jadval: [weekday => slotlar]. */
    public static function week(object $u): array
    {
        $rows = DB::table('schedule_slots as sl')->join('groups as g', 'g.id', '=', 'sl.group_id')
            ->join('subjects as s', 's.id', '=', 'g.subject_id')->join('users as t', 't.id', '=', 'g.teacher_id')
            ->leftJoin('rooms as r', 'r.id', '=', DB::raw('COALESCE(sl.room_id, g.room_id)'))
            ->whereIn('g.id', self::groupIds($u))
            ->where(fn ($q) => $q->whereNull('sl.valid_to')->orWhere('sl.valid_to', '>=', DbUtil::now()->format('Y-m-d')))
            ->orderBy('sl.weekday')->orderBy('sl.start_time')
            ->get(['sl.weekday', 'sl.start_time', 'sl.end_time', 'g.name as group_name', 's.name as subject', 't.full_name as teacher', 'r.name as room']);
        $out = array_fill_keys(array_keys(ScheduleService::DAYS), []);
        foreach ($rows as $r) {
            $out[(int) $r->weekday][] = $r;
        }
        return $out;
    }

    /** Yaqinlashayotgan darslar (bekor qilinmagan, tugamagan). */
    public static function upcomingLessons(object $u, int $limit = 6): array
    {
        return DB::table('lessons as l')->join('groups as g', 'g.id', '=', 'l.group_id')->join('subjects as s', 's.id', '=', 'g.subject_id')
            ->join('users as t', 't.id', '=', 'l.teacher_id')->leftJoin('rooms as r', 'r.id', '=', 'l.room_id')
            ->whereIn('l.group_id', self::groupIds($u))->where('l.center_id', $u->center_id)
            ->whereIn('l.status', ['SCHEDULED', 'LIVE'])->where('l.planned_end_at', '>', DbUtil::nowStr())
            ->orderBy('l.planned_start_at')->limit($limit)
            ->get(['l.id', 'l.status', 'l.planned_start_at', 'l.planned_end_at', 'g.name as group_name', 's.name as subject', 't.full_name as teacher', 'r.name as room'])->all();
    }

    /** @return array{counts: array, percent: ?int, recent: array} */
    public static function attendance(object $u): array
    {
        $counts = DB::table('attendance as a')->join('lessons as l', 'l.id', '=', 'a.lesson_id')
            ->where('a.student_id', $u->id)->where('l.center_id', $u->center_id)
            ->selectRaw('a.status, COUNT(*) n')->groupBy('a.status')->pluck('n', 'status')->map(fn ($v) => (int) $v)->all();
        $total = array_sum($counts);
        $present = ($counts['PRESENT'] ?? 0) + ($counts['LATE'] ?? 0);
        $recent = DB::table('attendance as a')->join('lessons as l', 'l.id', '=', 'a.lesson_id')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->where('a.student_id', $u->id)->where('l.center_id', $u->center_id)->orderByDesc('l.planned_start_at')->limit(20)
            ->get(['a.status', 'l.planned_start_at', 'g.name as group_name'])->all();
        return ['counts' => $counts, 'percent' => $total ? (int) round($present / $total * 100) : null, 'recent' => $recent];
    }

    /** Baholar va o'rtacha ball (foizda). */
    public static function grades(object $u): array
    {
        $rows = DB::table('grades as gr')->join('groups as g', 'g.id', '=', 'gr.group_id')
            ->where('gr.student_id', $u->id)->where('gr.center_id', $u->center_id)->orderByDesc('gr.graded_at')->limit(200)
            ->get(['gr.kind', 'gr.score', 'gr.max_score', 'gr.comment', 'gr.graded_at', 'g.name as group_name'])->all();
        $pcts = array_map(fn ($r) => (float) $r->max_score > 0 ? (float) $r->score / (float) $r->max_score * 100 : 0, $rows);
        return ['rows' => $rows, 'avgPercent' => $pcts ? (int) round(array_sum($pcts) / count($pcts)) : null];
    }

    public static function homeworks(object $u): array
    {
        $ids = self::groupIds($u);
        return DB::table('homeworks as h')->join('groups as g', 'g.id', '=', 'h.group_id')
            ->leftJoin('homework_submissions as s', fn ($j) => $j->on('s.homework_id', '=', 'h.id')->where('s.student_id', $u->id))
            ->leftJoin('grades as gr', fn ($j) => $j->on('gr.submission_id', '=', 's.id'))
            ->whereIn('h.group_id', $ids)->where('h.center_id', $u->center_id)->whereNotNull('h.published_at')
            ->where(function ($q) use ($u) {
                $q->where('h.assign_mode', 'GROUP')->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('homework_targets as t')
                    ->whereColumn('t.homework_id', 'h.id')->where('t.student_id', $u->id));
            })
            ->orderByDesc('h.due_at')->limit(100)
            ->get(['h.id', 'h.title', 'h.description', 'h.kind', 'h.due_at', 'h.max_score', 'g.name as group_name',
                's.id as sub_id', 's.text as sub_text', 's.status as sub_status', 's.submitted_at', 'gr.score', 'gr.comment as gr_comment'])->all();
    }

    public static function submitHomework(object $u, int $homeworkId, string $text): void
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 5000) {
            Err::fail('BAD_INPUT', "Javob matnini kiriting (5000 belgigacha)");
        }
        $h = collect(self::homeworks($u))->firstWhere('id', $homeworkId);
        if (!$h) {
            Err::fail('NOT_FOUND', 'Vazifa topilmadi', 404);
        }
        if ($h->sub_status === 'GRADED') {
            Err::fail('BAD_STATE', "Baholangan vazifani o'zgartirib bo'lmaydi");
        }
        if ($h->due_at < DbUtil::nowStr()) {
            Err::fail('DUE_PASSED', "Topshirish muddati tugagan");
        }
        DB::table('homework_submissions')->upsert(
            [['homework_id' => $homeworkId, 'student_id' => $u->id, 'text' => $text, 'file_ids' => '[]', 'status' => 'SUBMITTED', 'submitted_at' => DbUtil::nowStr()]],
            ['homework_id', 'student_id'], ['text', 'status', 'submitted_at']
        );
    }

    /** Ota-onalar (bog'langan). */
    public static function parents(object $u): array
    {
        return DB::table('parent_student as p')->join('users as pu', 'pu.id', '=', 'p.parent_id')->where('p.student_id', $u->id)
            ->get(['pu.full_name', 'p.relation'])->all();
    }

    public static function changePassword(object $u, string $old, string $new): void
    {
        $row = DB::table('users')->where('id', $u->id)->first(['password']);
        if (!$row || !Hash::check($old, $row->password)) {
            Err::fail('BAD_CREDENTIALS', "Joriy parol noto'g'ri", 422);
        }
        // password_enc ni tozalaymiz: admin eski parolni endi ko'rmasligi kerak
        DB::table('users')->where('id', $u->id)->update(['password' => Hash::make($new), 'password_enc' => null, 'updated_at' => DbUtil::nowStr()]);
    }

    /** O'zlashtirish darajasi yorlig'i va rangi. @return array{label:string,tone:string} */
    public static function masteryLevel(?float $pct): array
    {
        if ($pct === null) {
            return ['label' => "Ma'lumot yo'q", 'tone' => ''];
        }
        if ($pct >= 85) {
            return ['label' => "A'lo", 'tone' => 'green'];
        }
        if ($pct >= 70) {
            return ['label' => 'Yaxshi', 'tone' => 'blue'];
        }
        if ($pct >= 55) {
            return ['label' => 'Qoniqarli', 'tone' => 'amber'];
        }
        return ['label' => 'Kuchaytirish kerak', 'tone' => 'red'];
    }

    /** Imtihon (60%) va boshqa baholar (40%) bo'yicha umumiy reyting ko'rsatkichi. */
    public static function combineRatingScore(?float $examAvg, ?float $otherGradeAvg): ?float
    {
        if ($examAvg !== null && $otherGradeAvg !== null) {
            return round(0.6 * $examAvg + 0.4 * $otherGradeAvg, 1);
        }
        if ($examAvg !== null) {
            return round($examAvg, 1);
        }
        if ($otherGradeAvg !== null) {
            return round($otherGradeAvg, 1);
        }
        return null;
    }

    /**
     * Mavzular kesimida xato va o'zlashtirish tahlili.
     * @param iterable<int, object|array> $rows har elementda subject, topic, is_correct bo'ladi
     * @return array{weak: object[], strong: object[], all: object[]}
     */
    public static function classifyTopics(iterable $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $r = (object) $row;
            $subj = trim((string) ($r->subject ?? 'Umumiy'));
            $topic = trim((string) ($r->topic ?? 'Umumiy'));
            $key = $subj.'||'.$topic;
            $map[$key] ??= ['subject' => $subj, 'topic' => $topic, 'total' => 0, 'correct' => 0, 'wrong' => 0];
            $map[$key]['total']++;
            $map[$key][!empty($r->is_correct) ? 'correct' : 'wrong']++;
        }

        $all = [];
        foreach ($map as $m) {
            $acc = $m['total'] > 0 ? (int) round($m['correct'] / $m['total'] * 100) : 0;
            $err = 100 - $acc;
            $tone = $acc < 50 ? 'red' : ($acc < 70 ? 'amber' : 'green');
            $advice = $acc < 50
                ? "Zudlik bilan qayta o'zlashtirish va qo'shimcha mashqlar ishlash tavsiya etiladi"
                : ($acc < 70 ? "Mavzuni takrorlash va xato savollarni qayta ko'rib chiqish kerak" : "Yaxshi o'zlashtirilgan");
            $all[] = (object) ($m + ['accuracy' => $acc, 'errorRate' => $err, 'tone' => $tone, 'advice' => $advice]);
        }

        usort($all, fn ($a, $b) => [$b->wrong, $a->accuracy, $b->total] <=> [$a->wrong, $a->accuracy, $a->total]);
        $weak = array_values(array_filter($all, fn ($t) => $t->wrong > 0 && $t->accuracy < 70));
        $strong = array_values(array_filter($all, fn ($t) => $t->accuracy >= 80));
        usort($strong, fn ($a, $b) => [$b->accuracy, $b->total] <=> [$a->accuracy, $a->total]);

        return ['weak' => $weak, 'strong' => $strong, 'all' => $all];
    }

    /** O'quvchi profili uchun to'liq tahlil: avvalgi imtihonlar, o'zlashtirish, markazdagi reyting va zaif mavzular. */
    public static function analytics(object $u): array
    {
        $cid = (int) $u->center_id;
        $sid = (int) $u->id;

        // 1. Avvalgi topshirilgan imtihonlar natijalari
        $examRows = DB::table('exam_attempts as a')
            ->join('exams as e', 'e.id', '=', 'a.exam_id')
            ->join('groups as g', 'g.id', '=', 'e.group_id')
            ->join('subjects as s', 's.id', '=', 'e.subject_id')
            ->where('a.student_id', $sid)->where('e.center_id', $cid)->where('a.status', 'SUBMITTED')
            ->orderByDesc('a.submitted_at')->limit(100)
            ->get(['a.id as attempt_id', 'a.exam_id', 'a.score', 'a.correct_count', 'a.total_count', 'a.submitted_at',
                'e.title', 'e.topics', 'e.max_score', 'e.group_id', 'e.subject_id', 'g.name as group_name', 's.name as subject'])
            ->map(function ($r) {
                $r->percent = (float) $r->max_score > 0 ? round((float) $r->score / (float) $r->max_score * 100, 1) : 0.0;
                return $r;
            })->all();

        $examPcts = array_map(fn ($r) => $r->percent, $examRows);
        $examAvg = $examPcts ? round(array_sum($examPcts) / count($examPcts), 1) : null;
        $examBest = $examPcts ? max($examPcts) : null;

        // 2. Baholar va davomat
        $gradeRows = DB::table('grades as gr')
            ->join('groups as g', 'g.id', '=', 'gr.group_id')
            ->join('subjects as s', 's.id', '=', 'g.subject_id')
            ->where('gr.student_id', $sid)->where('gr.center_id', $cid)
            ->get(['gr.group_id', 'gr.kind', 'gr.score', 'gr.max_score', 'g.name as group_name', 'g.subject_id', 's.name as subject']);

        $nonExamPcts = [];
        $allGradePcts = [];
        foreach ($gradeRows as $gr) {
            if ((float) $gr->max_score <= 0) {
                continue;
            }
            $p = (float) $gr->score / (float) $gr->max_score * 100;
            $allGradePcts[] = $p;
            if ($gr->kind !== 'EXAM') {
                $nonExamPcts[] = $p;
            }
        }
        $nonExamAvg = $nonExamPcts ? round(array_sum($nonExamPcts) / count($nonExamPcts), 1) : null;
        $allGradeAvg = $allGradePcts ? round(array_sum($allGradePcts) / count($allGradePcts), 1) : null;
        $overallPct = self::combineRatingScore($examAvg, $nonExamAvg ?? $allGradeAvg);
        $att = self::attendance($u);

        // 3. Fanlar / guruhlar bo'yicha o'zlashtirish ko'rsatkichlari
        $attByGroup = DB::table('attendance as a')->join('lessons as l', 'l.id', '=', 'a.lesson_id')
            ->where('a.student_id', $sid)->where('l.center_id', $cid)
            ->selectRaw("l.group_id, COUNT(*) as total, SUM(CASE WHEN a.status IN ('PRESENT','LATE') THEN 1 ELSE 0 END) as present")
            ->groupBy('l.group_id')->get()->keyBy('group_id');

        $subjectsMap = [];
        foreach (self::groups($u) as $g) {
            $subjectsMap[(int) $g->id] = [
                'group_id' => (int) $g->id, 'group_name' => $g->name, 'subject' => $g->subject, 'teacher' => $g->teacher,
                'exam_pcts' => [], 'other_pcts' => [], 'all_pcts' => [],
            ];
        }
        foreach ($examRows as $er) {
            $gid = (int) $er->group_id;
            $subjectsMap[$gid] ??= ['group_id' => $gid, 'group_name' => $er->group_name, 'subject' => $er->subject, 'teacher' => null, 'exam_pcts' => [], 'other_pcts' => [], 'all_pcts' => []];
            $subjectsMap[$gid]['exam_pcts'][] = $er->percent;
        }
        foreach ($gradeRows as $gr) {
            if ((float) $gr->max_score <= 0) {
                continue;
            }
            $gid = (int) $gr->group_id;
            $subjectsMap[$gid] ??= ['group_id' => $gid, 'group_name' => $gr->group_name, 'subject' => $gr->subject, 'teacher' => null, 'exam_pcts' => [], 'other_pcts' => [], 'all_pcts' => []];
            $p = (float) $gr->score / (float) $gr->max_score * 100;
            $subjectsMap[$gid]['all_pcts'][] = $p;
            if ($gr->kind !== 'EXAM') {
                $subjectsMap[$gid]['other_pcts'][] = $p;
            }
        }

        $subjects = [];
        foreach ($subjectsMap as $gid => $m) {
            $eAvg = $m['exam_pcts'] ? round(array_sum($m['exam_pcts']) / count($m['exam_pcts']), 1) : null;
            $oAvg = $m['other_pcts'] ? round(array_sum($m['other_pcts']) / count($m['other_pcts']), 1) : ($m['all_pcts'] ? round(array_sum($m['all_pcts']) / count($m['all_pcts']), 1) : null);
            $totPct = self::combineRatingScore($eAvg, $oAvg);
            $attRow = $attByGroup->get($gid);
            $attPct = ($attRow && $attRow->total > 0) ? (int) round($attRow->present / $attRow->total * 100) : null;
            $lvl = self::masteryLevel($totPct);
            $subjects[] = (object) [
                'group_id' => $gid, 'group_name' => $m['group_name'], 'subject' => $m['subject'], 'teacher' => $m['teacher'],
                'examAvg' => $eAvg, 'examsCount' => count($m['exam_pcts']), 'otherAvg' => $oAvg,
                'overall' => $totPct, 'attendance' => $attPct, 'level' => $lvl['label'], 'tone' => $lvl['tone'],
            ];
        }

        // 4. O'quv markazdagi reytingi
        $centerRank = self::centerRank($cid, $sid);

        // 5. Qaysi mavzudan ko'p xato qilingan (qayta o'zlashtirish kerak)
        $qRows = DB::table('exam_attempts as a')
            ->join('exams as e', 'e.id', '=', 'a.exam_id')
            ->join('subjects as s', 's.id', '=', 'e.subject_id')
            ->join('exam_questions as q', 'q.exam_id', '=', 'e.id')
            ->leftJoin('exam_answers as ea', fn ($j) => $j->on('ea.attempt_id', '=', 'a.id')->on('ea.question_id', '=', 'q.id'))
            ->where('a.student_id', $sid)->where('e.center_id', $cid)->where('a.status', 'SUBMITTED')
            ->get(['s.name as subject', 'q.topic as q_topic', 'e.topics as exam_topics', 'ea.is_correct'])
            ->map(function ($r) {
                $topic = trim((string) ($r->q_topic ?? ''));
                if ($topic === '') {
                    $topic = trim((string) ($r->exam_topics ?? '')) ?: ($r->subject.' (umumiy)');
                }
                return (object) ['subject' => $r->subject, 'topic' => $topic, 'is_correct' => (int) ($r->is_correct ?? 0)];
            });
        $topics = self::classifyTopics($qRows);

        return [
            'exams' => [
                'rows' => $examRows,
                'count' => count($examRows),
                'avgPercent' => $examAvg,
                'bestPercent' => $examBest,
                'totalCorrect' => array_sum(array_map(fn ($r) => (int) $r->correct_count, $examRows)),
                'totalQuestions' => array_sum(array_map(fn ($r) => (int) $r->total_count, $examRows)),
            ],
            'mastery' => [
                'overallPercent' => $overallPct,
                'level' => self::masteryLevel($overallPct),
                'gradesAvg' => $allGradeAvg,
                'attendance' => $att,
                'subjects' => $subjects,
            ],
            'centerRank' => $centerRank,
            'weakTopics' => $topics['weak'],
            'strongTopics' => $topics['strong'],
            'allTopics' => $topics['all'],
        ];
    }

    /** O'quv markazdagi reyting (faol o'quvchilar orasida). */
    private static function centerRank(int $centerId, int $studentId): array
    {
        $activeIds = DB::table('users')
            ->where('center_id', $centerId)->where('role', 'STUDENT')->where('status', 'ACTIVE')->whereNull('deleted_at')
            ->pluck('id')->map(fn ($v) => (int) $v)->all();

        $examStats = DB::table('exam_attempts as a')->join('exams as e', 'e.id', '=', 'a.exam_id')
            ->where('e.center_id', $centerId)->where('a.status', 'SUBMITTED')->where('e.max_score', '>', 0)
            ->selectRaw('a.student_id, AVG(a.score / e.max_score * 100) as avg_pct, COUNT(*) as cnt')
            ->groupBy('a.student_id')->get()->keyBy('student_id');

        $otherGradeStats = DB::table('grades')
            ->where('center_id', $centerId)->where('kind', '!=', 'EXAM')->where('max_score', '>', 0)
            ->selectRaw('student_id, AVG(score / max_score * 100) as avg_pct')
            ->groupBy('student_id')->get()->keyBy('student_id');

        $allGradeStats = DB::table('grades')
            ->where('center_id', $centerId)->where('max_score', '>', 0)
            ->selectRaw('student_id, AVG(score / max_score * 100) as avg_pct')
            ->groupBy('student_id')->get()->keyBy('student_id');

        $ranked = [];
        foreach ($activeIds as $id) {
            $e = $examStats->get($id);
            $o = $otherGradeStats->get($id) ?? $allGradeStats->get($id);
            $score = self::combineRatingScore($e ? (float) $e->avg_pct : null, $o ? (float) $o->avg_pct : null);
            if ($score !== null) {
                $ranked[] = ['id' => $id, 'score' => $score, 'exams' => $e ? (int) $e->cnt : 0];
            }
        }

        usort($ranked, fn ($a, $b) => [$b['score'], $b['exams'], $a['id']] <=> [$a['score'], $a['exams'], $b['id']]);

        $rank = null;
        $myScore = null;
        foreach ($ranked as $idx => $row) {
            if ($row['id'] === $studentId) {
                $rank = $idx + 1;
                $myScore = $row['score'];
                break;
            }
        }
        $rankedTotal = count($ranked);
        $centerAvg = $rankedTotal ? round(array_sum(array_column($ranked, 'score')) / $rankedTotal, 1) : null;
        $topPercent = ($rank && $rankedTotal) ? max(1, (int) ceil($rank / $rankedTotal * 100)) : null;

        return [
            'rank' => $rank,
            'rankedTotal' => $rankedTotal,
            'centerTotal' => count($activeIds),
            'score' => $myScore,
            'topPercent' => $topPercent,
            'centerAvg' => $centerAvg,
        ];
    }
}
