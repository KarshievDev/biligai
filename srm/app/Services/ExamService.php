<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Onlayn imtihon: ustoz savol yuklaydi, o'quvchi imtihon oynasi ichida yechadi, server baholaydi.
 * Invariant: to'g'ri javob (correct_index) hech qachon o'quvchiga yuborilmaydi; vaqt faqat server soati bilan.
 */
final class ExamService
{
    public const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

    /**
     * Matndan savollarni ajratadi. Qatorlar orasida bo'sh qator bo'lsa ham ishlaydi. Format:
     *   1. Savol matni
     *   Mavzu: Tenglamalar   (ixtiyoriy)
     *   A) variant
     *   B) variant
     *   Javob: B
     * @return array{questions: array<int, array{text:string,options:string[],correct:int,topic:?string}>, errors: string[]}
     */
    public static function parseBulk(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", trim($raw));
        if ($raw === '') {
            return ['questions' => [], 'errors' => []];
        }

        $questions = [];
        $errors = [];
        $cur = null;
        $hadBlank = false;
        $n = 0;

        $flush = static function () use (&$cur, &$questions, &$errors, &$n): void {
            if ($cur === null) {
                return;
            }
            $n++;
            if ($cur['text'] === '' || count($cur['opts']) < 2 || $cur['correct'] === null || $cur['correct'] === false || $cur['correct'] >= count($cur['opts'])) {
                $errors[] = "{$n}-savol: matn, kamida 2 variant va to'g'ri javob (Javob: B) kerak";
            } else {
                $questions[] = ['text' => $cur['text'], 'options' => $cur['opts'], 'correct' => (int) $cur['correct'], 'topic' => $cur['topic']];
            }
            $cur = null;
        };

        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                $hadBlank = true;
                continue;
            }

            $isAnswer = (bool) preg_match('/^(?:javob|answer|to\'g\'ri|togri)\s*[:=\-]\s*([A-Fa-f])\b/iu', $line, $mAns);
            $isTopic = !$isAnswer && (bool) preg_match('/^(?:mavzu|topic)\s*[:=\-]\s*(.+)$/iu', $line, $mTop);
            $isOpt = !$isAnswer && !$isTopic && (bool) preg_match('/^([A-Fa-f])[\)\.\:]\s*(.+)$/u', $line, $mOpt);
            $isNumbered = !$isAnswer && !$isTopic && !$isOpt && (bool) preg_match('/^\d+[\)\.]\s+/u', $line);

            $startsNew = $cur === null
                || $cur['correct'] !== null
                || ($hadBlank && ($cur['opts'] !== [] && !$isAnswer && !$isTopic && !$isOpt))
                || ($hadBlank && $cur['text'] !== '' && $isNumbered);

            if ($startsNew) {
                $flush();
                $cur = ['text' => '', 'opts' => [], 'correct' => null, 'topic' => null];
            }
            $hadBlank = false;

            if ($isAnswer) {
                $cur['correct'] = array_search(strtoupper($mAns[1]), self::LETTERS, true);
            } elseif ($isTopic) {
                $t = trim($mTop[1]);
                $cur['topic'] = $t !== '' ? mb_substr($t, 0, 200) : null;
            } elseif ($isOpt) {
                $idx = array_search(strtoupper($mOpt[1]), self::LETTERS, true);
                if ($idx === count($cur['opts'])) {
                    $cur['opts'][] = trim($mOpt[2]);
                } else {
                    $errors[] = ($n + 1)."-savol: variantlar A dan boshlab tartib bilan bo'lsin";
                }
            } elseif ($cur['opts'] === []) {
                $cur['text'] .= ($cur['text'] === '' ? '' : ' ').preg_replace('/^\d+[\)\.]\s*/u', '', $line);
            }
        }
        $flush();

        return ['questions' => $questions, 'errors' => $errors];
    }

    public static function ownExam(object $user, int $examId): object
    {
        $e = DB::table('exams as e')->join('groups as g', 'g.id', '=', 'e.group_id')
            ->where('e.id', $examId)->where('e.center_id', $user->center_id)
            ->first(['e.*', 'g.name as group_name', 'g.teacher_id']);
        abort_if(!$e, 404, 'Imtihon topilmadi');
        abort_if($user->role === 'TEACHER' && (int) $e->teacher_id !== (int) $user->id, 403, 'Bu sizning guruhingiz imtihoni emas');
        return $e;
    }

    public static function addQuestions(int $examId, array $questions): int
    {
        $order = (int) DB::table('exam_questions')->where('exam_id', $examId)->max('order_no');
        $rows = [];
        foreach ($questions as $q) {
            $topic = isset($q['topic']) && trim((string) $q['topic']) !== '' ? mb_substr(trim((string) $q['topic']), 0, 200) : null;
            $rows[] = ['exam_id' => $examId, 'order_no' => ++$order, 'topic' => $topic, 'text' => $q['text'], 'options' => json_encode(array_values($q['options']), JSON_UNESCAPED_UNICODE),
                'correct_index' => $q['correct'], 'points' => $q['points'] ?? 1];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('exam_questions')->insert($chunk);
        }
        return count($rows);
    }

    /** Imtihon oynasi: [boshlanish, tugash] UTC Carbon. */
    public static function window(object $exam): array
    {
        $s = DbUtil::ts($exam->scheduled_at);
        return [$s, $s->copy()->addMinutes((int) $exam->duration_min)];
    }

    /** upcoming | open | closed */
    public static function phase(object $exam): string
    {
        [$s, $e] = self::window($exam);
        $now = DbUtil::now();
        return $now->lt($s) ? 'upcoming' : ($now->gte($e) ? 'closed' : 'open');
    }

    /** O'quvchining imtihonlari (o'z guruhlari), natijasi bilan. */
    public static function forStudent(object $user): array
    {
        $rows = DB::table('exams as e')->join('group_student as gs', function ($j) use ($user) {
                $j->on('gs.group_id', '=', 'e.group_id')->where('gs.student_id', $user->id)->whereNull('gs.left_at');
            })
            ->join('groups as g', 'g.id', '=', 'e.group_id')->join('subjects as s', 's.id', '=', 'e.subject_id')
            ->leftJoin('exam_attempts as a', fn ($j) => $j->on('a.exam_id', '=', 'e.id')->where('a.student_id', $user->id))
            ->where('e.center_id', $user->center_id)
            ->orderByDesc('e.scheduled_at')->limit(60)
            ->get(['e.*', 'g.name as group_name', 's.name as subject', 'a.id as attempt_id', 'a.status as attempt_status', 'a.score', 'a.correct_count', 'a.total_count'])
            ->map(function ($e) {
                $e->phase = self::phase($e);
                $e->questions = (int) DB::table('exam_questions')->where('exam_id', $e->id)->count();
                return $e;
            })->all();
        return $rows;
    }

    private static function studentExam(object $user, int $examId): object
    {
        $e = DB::table('exams as e')->join('group_student as gs', function ($j) use ($user) {
                $j->on('gs.group_id', '=', 'e.group_id')->where('gs.student_id', $user->id)->whereNull('gs.left_at');
            })
            ->join('groups as g', 'g.id', '=', 'e.group_id')->join('subjects as s', 's.id', '=', 'e.subject_id')
            ->where('e.id', $examId)->where('e.center_id', $user->center_id)->first(['e.*', 'g.name as group_name', 's.name as subject']);
        abort_if(!$e, 404, 'Imtihon topilmadi');
        return $e;
    }

    /**
     * Imtihonni boshlaydi (yoki davom ettiradi). Faqat imtihon oynasida. Qaytadi: exam, attempt, savollar (javobsiz), saqlangan javoblar.
     */
    public static function begin(object $user, int $examId): array
    {
        $exam = self::studentExam($user, $examId);
        $attempt = DB::table('exam_attempts')->where('exam_id', $examId)->where('student_id', $user->id)->first();
        if ($attempt) {
            $attempt = self::finalizeIfDue($attempt, $exam);
        } else {
            $phase = self::phase($exam);
            if ($phase !== 'open') {
                Err::fail('EXAM_CLOSED', $phase === 'upcoming' ? 'Imtihon hali boshlanmagan' : 'Imtihon vaqti tugagan', 403);
            }
            if (!DB::table('exam_questions')->where('exam_id', $examId)->exists()) {
                Err::fail('NO_QUESTIONS', "Bu imtihonga hali savollar yuklanmagan", 422);
            }
            [, $end] = self::window($exam);
            DB::table('exam_attempts')->insertOrIgnore([[
                'exam_id' => $examId, 'student_id' => $user->id, 'started_at' => DbUtil::nowStr(),
                'deadline_at' => $end->format('Y-m-d H:i:s'), 'status' => 'IN_PROGRESS',
            ]]);
            $attempt = DB::table('exam_attempts')->where('exam_id', $examId)->where('student_id', $user->id)->first();
        }
        $questions = [];
        $answers = [];
        if ($attempt->status === 'IN_PROGRESS') {
            $questions = DB::table('exam_questions')->where('exam_id', $examId)->orderBy('order_no')->get(['id', 'order_no', 'topic', 'text', 'options'])
                ->map(fn ($q) => ['id' => (int) $q->id, 'no' => (int) $q->order_no, 'topic' => $q->topic, 'text' => $q->text, 'options' => json_decode($q->options, true)])->all();
            $answers = DB::table('exam_answers')->where('attempt_id', $attempt->id)->pluck('choice', 'question_id')->map(fn ($v) => (int) $v)->all();
        }
        return ['exam' => $exam, 'attempt' => $attempt, 'questions' => $questions, 'answers' => $answers];
    }

    public static function saveAnswer(object $user, int $examId, int $questionId, int $choice): void
    {
        $exam = self::studentExam($user, $examId);
        $attempt = DB::table('exam_attempts')->where('exam_id', $examId)->where('student_id', $user->id)->first();
        if (!$attempt || $attempt->status !== 'IN_PROGRESS' || DbUtil::now()->gte(DbUtil::ts($attempt->deadline_at))) {
            if ($attempt) {
                self::finalizeIfDue($attempt, $exam);
            }
            Err::fail('EXAM_CLOSED', 'Imtihon vaqti tugagan yoki boshlanmagan', 403);
        }
        $q = DB::table('exam_questions')->where('id', $questionId)->where('exam_id', $examId)->first(['options']);
        if (!$q || $choice < 0 || $choice >= count(json_decode($q->options, true))) {
            Err::fail('BAD_INPUT', "Savol yoki variant noto'g'ri");
        }
        DB::table('exam_answers')->upsert([['attempt_id' => $attempt->id, 'question_id' => $questionId, 'choice' => $choice, 'is_correct' => null]], ['attempt_id', 'question_id'], ['choice']);
    }

    /** Yakunlaydi va baholaydi (idempotent). */
    public static function submit(object $user, int $examId): object
    {
        $exam = self::studentExam($user, $examId);
        $attempt = DB::table('exam_attempts')->where('exam_id', $examId)->where('student_id', $user->id)->first();
        if (!$attempt) {
            Err::fail('NOT_FOUND', 'Imtihon boshlanmagan', 404);
        }
        return self::grade($attempt, $exam);
    }

    private static function finalizeIfDue(object $attempt, object $exam): object
    {
        if ($attempt->status === 'IN_PROGRESS' && DbUtil::now()->gte(DbUtil::ts($attempt->deadline_at))) {
            return self::grade($attempt, $exam);
        }
        return $attempt;
    }

    /** Ball = to'g'ri javoblar ballari / jami ball * exams.max_score. */
    public static function grade(object $attempt, object $exam): object
    {
        if ($attempt->status === 'SUBMITTED') {
            return $attempt;
        }
        DB::transaction(function () use ($attempt, $exam) {
            $locked = DB::table('exam_attempts')->where('id', $attempt->id)->lockForUpdate()->first();
            if ($locked->status === 'SUBMITTED') {
                return;
            }
            $qs = DB::table('exam_questions')->where('exam_id', $exam->id)->get(['id', 'correct_index', 'points']);
            $given = DB::table('exam_answers')->where('attempt_id', $attempt->id)->pluck('choice', 'question_id');
            $total = (float) $qs->sum('points');
            $got = 0.0;
            $correct = 0;
            foreach ($qs as $q) {
                $ok = isset($given[$q->id]) && (int) $given[$q->id] === (int) $q->correct_index;
                if (isset($given[$q->id])) {
                    DB::table('exam_answers')->where('attempt_id', $attempt->id)->where('question_id', $q->id)->update(['is_correct' => $ok]);
                }
                if ($ok) {
                    $got += (float) $q->points;
                    $correct++;
                }
            }
            $score = $total > 0 ? round($got / $total * (float) $exam->max_score, 2) : 0;
            DB::table('exam_attempts')->where('id', $attempt->id)->update([
                'status' => 'SUBMITTED', 'submitted_at' => DbUtil::nowStr(), 'score' => $score,
                'correct_count' => $correct, 'total_count' => $qs->count(),
            ]);
            // Jurnal (baholar) ga ham yoziladi
            DbUtil::insert('grades', [
                'center_id' => $exam->center_id, 'student_id' => $attempt->student_id, 'group_id' => $exam->group_id, 'kind' => 'EXAM',
                'score' => $score, 'max_score' => $exam->max_score, 'comment' => $exam->title, 'exam_id' => $exam->id,
                'graded_by' => DB::table('groups')->where('id', $exam->group_id)->value('teacher_id'), 'graded_at' => DbUtil::nowStr(),
            ]);
        });
        return DB::table('exam_attempts')->where('id', $attempt->id)->first();
    }

    /** Imtihon natijalari (ustoz uchun): guruhdagi har bir o'quvchi. */
    public static function results(object $exam): array
    {
        return DB::table('group_student as gs')->join('users as u', 'u.id', '=', 'gs.student_id')
            ->leftJoin('exam_attempts as a', fn ($j) => $j->on('a.student_id', '=', 'u.id')->where('a.exam_id', $exam->id))
            ->where('gs.group_id', $exam->group_id)->whereNull('gs.left_at')->orderBy('u.full_name')
            ->get(['u.id', 'u.full_name', 'a.status', 'a.score', 'a.correct_count', 'a.total_count', 'a.submitted_at'])->all();
    }

    /** Topshirilgan imtihon bo'yicha mavzular kesimidagi tahlil va savollar (faqat SUBMITTED holatda chaqiriladi). */
    public static function attemptTopicSummary(int $attemptId, object $exam): array
    {
        $rows = DB::table('exam_questions as q')
            ->leftJoin('exam_answers as a', fn ($j) => $j->on('a.question_id', '=', 'q.id')->where('a.attempt_id', $attemptId))
            ->where('q.exam_id', $exam->id)
            ->orderBy('q.order_no')
            ->get(['q.id', 'q.order_no', 'q.topic', 'q.text', 'q.options', 'q.correct_index', 'q.points', 'a.choice', 'a.is_correct']);
        $fallback = trim((string) ($exam->topics ?? '')) ?: $exam->subject;
        $byTopic = [];
        $questions = [];
        foreach ($rows as $r) {
            $topic = trim((string) ($r->topic ?? '')) ?: $fallback;
            $choice = $r->choice !== null ? (int) $r->choice : null;
            $correctIdx = (int) $r->correct_index;
            $ok = $choice !== null && ($r->is_correct !== null ? (bool) $r->is_correct : $choice === $correctIdx);
            $byTopic[$topic] ??= ['topic' => $topic, 'total' => 0, 'correct' => 0, 'wrong' => 0];
            $byTopic[$topic]['total']++;
            $byTopic[$topic][$ok ? 'correct' : 'wrong']++;
            $questions[] = (object) [
                'id' => (int) $r->id,
                'order_no' => (int) $r->order_no,
                'topic' => trim((string) ($r->topic ?? '')) ?: null,
                'text' => $r->text,
                'options' => json_decode((string) $r->options, true) ?: [],
                'correct_index' => $correctIdx,
                'choice' => $choice,
                'is_correct' => $ok,
                'points' => (float) $r->points,
            ];
        }
        $topics = array_values(array_map(function ($t) {
            $t['accuracy'] = $t['total'] > 0 ? (int) round($t['correct'] / $t['total'] * 100) : 0;
            return (object) $t;
        }, $byTopic));
        usort($topics, fn ($a, $b) => [$b->wrong, $a->accuracy] <=> [$a->wrong, $b->accuracy]);
        return ['topics' => $topics, 'questions' => $questions];
    }

    /** O'quvchining topshirilgan imtihon natijasi va savollar tahlili (staff/ota-ona ko'rishi uchun). */
    public static function submittedResultForStudent(int $studentId, int $centerId, int $examId): array
    {
        $row = DB::table('exam_attempts as a')
            ->join('exams as e', 'e.id', '=', 'a.exam_id')
            ->join('groups as g', 'g.id', '=', 'e.group_id')
            ->join('subjects as s', 's.id', '=', 'e.subject_id')
            ->where('a.student_id', $studentId)->where('a.exam_id', $examId)
            ->where('e.center_id', $centerId)->where('a.status', 'SUBMITTED')
            ->first(['a.*', 'e.title', 'e.topics', 'e.max_score', 'e.group_id', 'e.subject_id', 'g.name as group_name', 's.name as subject']);
        abort_if(!$row, 404, 'Topshirilgan imtihon natijasi topilmadi');
        $exam = (object) ['id' => (int) $row->exam_id, 'title' => $row->title, 'topics' => $row->topics, 'max_score' => $row->max_score, 'group_name' => $row->group_name, 'subject' => $row->subject];
        return ['exam' => $exam, 'attempt' => $row, 'breakdown' => self::attemptTopicSummary((int) $row->id, $exam)];
    }

    public static function dayLabel(Carbon $c): string
    {
        return $c->format('d.m.Y');
    }
}
