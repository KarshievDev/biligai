<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Services\ChatService;
use App\Services\ExamService;
use App\Services\LessonService;
use App\Services\Notifier;
use App\Services\StudentService;
use App\Support\DbUtil;
use App\Support\Fmt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherController extends Controller
{
    public function today() { return view('teacher.today'); }

    public function start(Request $r, int $lesson)
    {
        $l = LessonService::ownLesson($r->user(), $lesson);
        abort_if($l->status !== 'SCHEDULED', 404);
        $g = DB::table('groups')->where('id', $l->group_id)->first();
        return view('teacher.start', ['lesson' => $l, 'group' => $g]);
    }

    public function session(Request $r, int $session)
    {
        LessonService::ownSession($r->user(), $session);
        return view('teacher.session', ['sessionId' => $session]);
    }

    public function groups(Request $r)
    {
        $u = $r->user();
        $q = DB::table('groups as g')->join('subjects as s', 's.id', '=', 'g.subject_id')->where('g.center_id', $u->center_id)->whereNull('g.deleted_at')
            ->selectRaw('g.id, g.name, s.name subject, (SELECT COUNT(*) FROM group_student gs WHERE gs.group_id = g.id AND gs.left_at IS NULL) students');
        if ($u->role === 'TEACHER') $q->where('g.teacher_id', $u->id);
        return view('teacher.groups', ['groups' => $q->get()]);
    }

    /** Guruh chatlari ro'yxati (faqat o'qituvchi; admin a'zo emas). */
    public function chats(Request $r)
    {
        abort_if($r->user()->role !== 'TEACHER', 403, 'Chat faqat guruh o\'qituvchisi va o\'quvchilari uchun');
        return view('teacher.chats', ['groups' => collect(ChatService::groupsFor($r->user()))]);
    }

    public function chat(Request $r, int $id)
    {
        $g = Access::chatGroup($r->user(), $id);
        return view('teacher.chat', [
            'groups' => collect(ChatService::groupsFor($r->user())),
            'group' => $g,
            'members' => ChatService::members($g),
        ]);
    }

    public function group(Request $r, int $id)
    {
        $g = Access::teacherGroup($r->user(), $id);
        $students = DB::table('group_student as gs')->join('users as u', 'u.id', '=', 'gs.student_id')->where('gs.group_id', $id)->whereNull('gs.left_at')
            ->orderBy('u.full_name')->get(['u.id', 'u.full_name', 'u.phone']);
        $att = DB::table('attendance as a')->join('lessons as l', 'l.id', '=', 'a.lesson_id')->where('l.group_id', $id)->selectRaw('a.status, COUNT(*) n')->groupBy('a.status')->pluck('n', 'status');
        $attTotal = (int) $att->sum();
        $hw = DB::table('homeworks')->where('group_id', $id)->orderByDesc('due_at')->limit(100)->get();
        $subCounts = DB::table('homework_submissions')->whereIn('homework_id', $hw->pluck('id')->all() ?: [0])->selectRaw('homework_id, COUNT(*) n')->groupBy('homework_id')->pluck('n', 'homework_id');
        $openHw = (int) $r->query('hw');
        return view('teacher.group', [
            'group' => $g, 'students' => $students, 'tab' => $r->query('tab', 'students'),
            'avg' => DB::table('grades')->where('group_id', $id)->avg('score'),
            'attPercent' => $attTotal ? (int) round((((int) ($att['PRESENT'] ?? 0)) + ((int) ($att['LATE'] ?? 0))) / $attTotal * 100) : null,
            'topics' => DB::table('syllabus_topics')->where('group_id', $id)->orderBy('order_no')->get(),
            'grades' => DB::table('grades')->where('group_id', $id)->orderByDesc('graded_at')->limit(300)->get(),
            'homeworks' => $hw, 'subCounts' => $subCounts,
            'submissions' => $openHw ? DB::table('homework_submissions as s')->join('homeworks as h', 'h.id', '=', 's.homework_id')->where('s.homework_id', $openHw)->where('h.group_id', $id)
                ->orderBy('s.submitted_at')->get(['s.*', 'h.max_score']) : collect(),
            'openHw' => $openHw,
            'names' => $students->pluck('full_name', 'id'),
        ]);
    }

    // ---- imtihonlar (savollarni yuklash, natijalar) ----

    public function exams(Request $r)
    {
        $u = $r->user();
        $q = DB::table('exams as e')->join('groups as g', 'g.id', '=', 'e.group_id')->join('subjects as s', 's.id', '=', 'e.subject_id')
            ->where('e.center_id', $u->center_id)->whereNull('g.deleted_at')
            ->selectRaw('e.*, g.name group_name, s.name subject, (SELECT COUNT(*) FROM exam_questions q WHERE q.exam_id = e.id) qcount,
                (SELECT COUNT(*) FROM exam_attempts a WHERE a.exam_id = e.id AND a.status = \'SUBMITTED\') done,
                (SELECT COUNT(*) FROM group_student gs WHERE gs.group_id = e.group_id AND gs.left_at IS NULL) members')
            ->orderByDesc('e.scheduled_at')->limit(100);
        if ($u->role === 'TEACHER') $q->where('g.teacher_id', $u->id);
        $groups = DB::table('groups')->where('center_id', $u->center_id)->whereNull('deleted_at')->when($u->role === 'TEACHER', fn ($w) => $w->where('teacher_id', $u->id))->orderBy('name')->get(['id', 'name']);
        return view('teacher.exams', ['exams' => $q->get(), 'groups' => $groups]);
    }

    public function addExam(Request $r): RedirectResponse
    {
        $d = $r->validate(['group_id' => 'required|integer', 'title' => 'required|string|max:255', 'topics' => 'nullable|string|max:2000',
            'scheduled_at' => 'required|date', 'duration_min' => 'required|integer|min:10|max:600']);
        $g = Access::teacherGroup($r->user(), (int) $d['group_id']);
        $id = DbUtil::insert('exams', ['center_id' => $g->center_id, 'group_id' => $g->id, 'subject_id' => $g->subject_id, 'title' => $d['title'],
            'topics' => $d['topics'] ?? null, 'scheduled_at' => Fmt::localToUtc($d['scheduled_at']), 'duration_min' => $d['duration_min']]);
        return redirect("/teacher/exams/{$id}")->with('ok', 'Imtihon yaratildi. Endi savollarni yuklang');
    }

    public function exam(Request $r, int $id)
    {
        $e = ExamService::ownExam($r->user(), $id);
        return view('teacher.exam', [
            'exam' => $e,
            'questions' => DB::table('exam_questions')->where('exam_id', $id)->orderBy('order_no')->get()->map(function ($q) { $q->options = json_decode($q->options, true); return $q; }),
            'results' => ExamService::results($e),
            'phase' => ExamService::phase($e),
        ]);
    }

    /** Savollar: matnli import (Javob: B formati) yoki .txt fayl yuklash. */
    public function importQuestions(Request $r, int $id): RedirectResponse
    {
        $e = ExamService::ownExam($r->user(), $id);
        $r->validate(['bulk' => 'nullable|string|max:200000', 'file' => 'nullable|file|mimes:txt|max:512']);
        $raw = (string) $r->input('bulk', '');
        if ($r->hasFile('file')) $raw .= "\n\n".file_get_contents($r->file('file')->getRealPath());
        if (trim($raw) === '') return back()->withErrors(['bulk' => 'Savollar matnini kiriting yoki .txt fayl tanlang']);
        if (ExamService::phase($e) !== 'upcoming' && DB::table('exam_attempts')->where('exam_id', $id)->exists()) {
            return back()->withErrors(['bulk' => 'Imtihon boshlangan: savollarni o\'zgartirib bo\'lmaydi']);
        }
        $p = ExamService::parseBulk($raw);
        if ($p['errors']) return back()->withErrors(['bulk' => implode(' · ', array_slice($p['errors'], 0, 5))])->withInput();
        if (!$p['questions']) return back()->withErrors(['bulk' => 'Hech qanday savol topilmadi'])->withInput();
        $n = ExamService::addQuestions($id, $p['questions']);
        return back()->with('ok', "{$n} ta savol yuklandi");
    }

    public function addQuestion(Request $r, int $id): RedirectResponse
    {
        $e = ExamService::ownExam($r->user(), $id);
        $d = $r->validate(['text' => 'required|string|max:2000', 'topic' => 'nullable|string|max:200', 'options' => 'required|array|min:2|max:6', 'options.*' => 'nullable|string|max:500', 'correct' => 'required|integer|min:0|max:5']);
        $opts = array_values(array_filter(array_map('trim', $d['options']), fn ($o) => $o !== ''));
        if (count($opts) < 2 || $d['correct'] >= count($opts)) return back()->withErrors(['text' => 'Kamida 2 variant va to\'g\'ri javobni belgilang'])->withInput();
        if (DB::table('exam_attempts')->where('exam_id', $id)->exists()) return back()->withErrors(['text' => 'Imtihon boshlangan: savollarni o\'zgartirib bo\'lmaydi']);
        ExamService::addQuestions($id, [['text' => $d['text'], 'topic' => $d['topic'] ?? null, 'options' => $opts, 'correct' => (int) $d['correct']]]);
        return back()->with('ok', 'Savol qo\'shildi');
    }

    public function deleteQuestion(Request $r, int $id, int $q): RedirectResponse
    {
        ExamService::ownExam($r->user(), $id);
        if (DB::table('exam_attempts')->where('exam_id', $id)->exists()) return back()->withErrors(['text' => 'Imtihon boshlangan: savolni o\'chirib bo\'lmaydi']);
        DB::table('exam_questions')->where('id', $q)->where('exam_id', $id)->delete();
        return back()->with('ok', 'Savol o\'chirildi');
    }

    public function addTopic(Request $r, int $id): RedirectResponse
    {
        Access::teacherGroup($r->user(), $id);
        $d = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:2000']);
        $next = (int) DB::table('syllabus_topics')->where('group_id', $id)->max('order_no') + 1;
        DB::table('syllabus_topics')->insert(['group_id' => $id, 'order_no' => $next, 'title' => $d['title'], 'description' => $d['description'] ?? null]);
        return redirect("/teacher/groups/{$id}?tab=syllabus");
    }

    public function topicStatus(Request $r, int $id, int $topic): RedirectResponse
    {
        Access::teacherGroup($r->user(), $id);
        $d = $r->validate(['status' => 'required|in:PLANNED,DONE,SKIPPED']);
        DB::table('syllabus_topics')->where('id', $topic)->where('group_id', $id)
            ->update(['status' => $d['status'], 'done_at' => $d['status'] === 'DONE' ? DbUtil::nowStr() : null]);
        return redirect("/teacher/groups/{$id}?tab=syllabus");
    }

    private function notifyGrade(int $studentId, float $score, float $max, string $kind): void
    {
        $name = DB::table('users')->where('id', $studentId)->value('full_name');
        $pct = $score / $max * 100;
        $text = "{$name}: {$score}/{$max} ({$kind})";
        Notifier::notify($studentId, 'GRADE_NEW', 'Yangi baho', $text);
        if ($pct < 50 || $pct >= 90) {
            Notifier::notifyMany(Access::parentIds($studentId), 'GRADE_NEW', $pct < 50 ? 'Past baho' : 'A\'lo baho', $text, ['studentId' => $studentId]);
        }
    }

    public function addGrade(Request $r, int $id): RedirectResponse
    {
        $g = Access::teacherGroup($r->user(), $id);
        $d = $r->validate(['student_id' => 'required|integer', 'kind' => 'required|in:ACTIVITY,HOMEWORK,EXAM', 'score' => 'required|numeric|min:0',
            'max_score' => 'required|numeric|min:1', 'comment' => 'nullable|string|max:1000']);
        if ($d['score'] > $d['max_score']) return back()->withErrors(['score' => 'Ball maksimaldan oshmasligi kerak']);
        $member = DB::table('group_student')->where('group_id', $id)->where('student_id', $d['student_id'])->whereNull('left_at')->exists();
        if (!$member) return back()->withErrors(['student_id' => 'O\'quvchi bu guruhda emas']);
        DbUtil::insert('grades', ['center_id' => $g->center_id, 'student_id' => $d['student_id'], 'group_id' => $id, 'kind' => $d['kind'], 'score' => $d['score'],
            'max_score' => $d['max_score'], 'comment' => $d['comment'] ?? null, 'graded_by' => $r->user()->id, 'graded_at' => DbUtil::nowStr()]);
        $this->notifyGrade((int) $d['student_id'], (float) $d['score'], (float) $d['max_score'], $d['kind']);
        return redirect("/teacher/groups/{$id}?tab=grades")->with('ok', 'Baho qo\'yildi');
    }

    public function addHomework(Request $r, int $id): RedirectResponse
    {
        $g = Access::teacherGroup($r->user(), $id);
        $d = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:5000', 'kind' => 'required|in:TEXT,FILE',
            'due_at' => 'required|date', 'max_score' => 'required|numeric|min:1|max:1000', 'student_ids' => 'nullable|array']);
        $ids = array_map('intval', $d['student_ids'] ?? []);
        $valid = $ids ? DB::table('group_student')->where('group_id', $id)->whereNull('left_at')->whereIn('student_id', $ids)->pluck('student_id')->map(fn ($v) => (int) $v)->all() : [];
        $hid = DbUtil::insert('homeworks', ['center_id' => $g->center_id, 'group_id' => $id, 'teacher_id' => $r->user()->id, 'title' => $d['title'],
            'description' => $d['description'] ?? null, 'kind' => $d['kind'], 'due_at' => Fmt::localToUtc($d['due_at']), 'max_score' => $d['max_score'],
            'assign_mode' => $valid ? 'INDIVIDUAL' : 'GROUP', 'file_ids' => '[]', 'published_at' => DbUtil::nowStr()]);
        foreach ($valid as $sid) DB::table('homework_targets')->insert(['homework_id' => $hid, 'student_id' => $sid]);
        $targets = $valid ?: DB::table('group_student')->where('group_id', $id)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        Notifier::notifyMany($targets, 'HOMEWORK_NEW', 'Yangi uyga vazifa', $d['title'], ['homeworkId' => $hid]);
        return redirect("/teacher/groups/{$id}?tab=homework")->with('ok', 'Vazifa berildi');
    }

    public function gradeSubmission(Request $r, int $id, int $submission): RedirectResponse
    {
        $g = Access::teacherGroup($r->user(), $id);
        $d = $r->validate(['score' => 'required|numeric|min:0', 'comment' => 'nullable|string|max:1000']);
        $s = DB::table('homework_submissions as s')->join('homeworks as h', 'h.id', '=', 's.homework_id')->where('s.id', $submission)->where('h.group_id', $id)->first(['s.*', 'h.max_score']);
        abort_if(!$s, 404);
        if ($d['score'] > $s->max_score) return back()->withErrors(['score' => 'Ball maksimaldan oshmasligi kerak']);
        DB::transaction(function () use ($s, $d, $g, $r, $id) {
            DB::table('homework_submissions')->where('id', $s->id)->update(['status' => 'GRADED']);
            DbUtil::insert('grades', ['center_id' => $g->center_id, 'student_id' => $s->student_id, 'group_id' => $id, 'kind' => 'HOMEWORK', 'score' => $d['score'],
                'max_score' => $s->max_score, 'comment' => $d['comment'] ?? null, 'submission_id' => $s->id, 'graded_by' => $r->user()->id, 'graded_at' => DbUtil::nowStr()]);
        });
        $this->notifyGrade((int) $s->student_id, (float) $d['score'], (float) $s->max_score, 'HOMEWORK');
        return redirect("/teacher/groups/{$id}?tab=homework&hw={$s->homework_id}")->with('ok', 'Baholandi');
    }

    public function studentProfile(Request $r, int $id)
    {
        $s = Access::staffStudent($r->user(), $id);
        return view('student.staff_profile', [
            'student' => $s, 'backUrl' => url()->previous() ?: '/teacher/groups',
            'groups' => StudentService::groups($s),
            'parents' => StudentService::parents($s),
            'analytics' => StudentService::analytics($s),
        ]);
    }

    public function studentExam(Request $r, int $id, int $examId)
    {
        $s = Access::staffStudent($r->user(), $id);
        return view('student.result', ExamService::submittedResultForStudent((int) $s->id, (int) $s->center_id, $examId) + [
            'backUrl' => "/teacher/students/{$id}", 'backLabel' => $s->full_name, 'profileUrl' => null,
        ]);
    }
}
