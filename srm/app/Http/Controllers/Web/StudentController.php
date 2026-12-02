<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Services\ChatService;
use App\Services\ExamService;
use App\Services\StudentService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** O'quvchi veb-paneli: profil, jadval, davomat, baholar, uyga vazifa, onlayn imtihon. */
class StudentController extends Controller
{
    private function errMsg(HttpResponseException $e): string
    {
        return json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
    }

    public function home(Request $r)
    {
        $u = $r->user();
        $att = StudentService::attendance($u);
        $grades = StudentService::grades($u);
        $hw = StudentService::homeworks($u);
        $open = array_filter($hw, fn ($h) => !$h->sub_id && $h->due_at >= \App\Support\DbUtil::nowStr());
        $exams = array_filter(ExamService::forStudent($u), fn ($e) => $e->phase !== 'closed');
        return view('student.home', [
            'groups' => StudentService::groups($u), 'lessons' => StudentService::upcomingLessons($u), 'att' => $att,
            'avg' => $grades['avgPercent'], 'recentGrades' => array_slice($grades['rows'], 0, 5),
            'openHw' => array_slice(array_values($open), 0, 4), 'openHwCount' => count($open), 'exams' => array_slice(array_values($exams), 0, 3),
        ]);
    }

    public function schedule(Request $r)
    {
        return view('student.schedule', ['week' => StudentService::week($r->user()), 'todayIso' => \Carbon\Carbon::now(\App\Support\Settings::timezone((int) $r->user()->center_id))->dayOfWeekIso]);
    }

    public function grades(Request $r)
    {
        $u = $r->user();
        return view('student.grades', ['g' => StudentService::grades($u), 'att' => StudentService::attendance($u)]);
    }

    public function homework(Request $r)
    {
        return view('student.homework', ['items' => StudentService::homeworks($r->user())]);
    }

    public function submitHomework(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['text' => 'required|string|max:5000']);
        try {
            StudentService::submitHomework($r->user(), $id, $d['text']);
        } catch (HttpResponseException $e) {
            return back()->withErrors(['err' => $this->errMsg($e)])->withInput();
        }
        return back()->with('ok', 'Vazifa topshirildi');
    }

    public function profile(Request $r)
    {
        $u = $r->user();
        return view('student.profile', [
            'groups' => StudentService::groups($u), 'parents' => StudentService::parents($u),
            'center' => \Illuminate\Support\Facades\DB::table('centers')->where('id', $u->center_id)->value('name'),
            'analytics' => StudentService::analytics($u),
        ]);
    }

    public function password(Request $r): RedirectResponse
    {
        $d = $r->validate(['old_password' => 'required|string', 'password' => 'required|string|min:8|max:200|confirmed']);
        try {
            StudentService::changePassword($r->user(), $d['old_password'], $d['password']);
        } catch (HttpResponseException $e) {
            return back()->withErrors(['old_password' => $this->errMsg($e)]);
        }
        return back()->with('ok', 'Parol yangilandi');
    }

    // ---- onlayn imtihon ----

    public function exams(Request $r)
    {
        return view('student.index', ['exams' => ExamService::forStudent($r->user())]);
    }

    public function exam(Request $r, int $id)
    {
        try {
            $d = ExamService::begin($r->user(), $id);
        } catch (HttpResponseException $e) {
            return redirect('/student/exams')->withErrors(['err' => $this->errMsg($e)]);
        }
        if ($d['attempt']->status === 'SUBMITTED') {
            return view('student.result', [
                'exam' => $d['exam'], 'attempt' => $d['attempt'],
                'breakdown' => ExamService::attemptTopicSummary((int) $d['attempt']->id, $d['exam']),
            ]);
        }
        return view('student.exam', $d + ['deadlineMs' => (int) floor(\App\Support\DbUtil::ts($d['attempt']->deadline_at)->getPreciseTimestamp(3)), 'serverNowMs' => \App\Support\DbUtil::nowMs()]);
    }

    public function answer(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['question_id' => 'required|integer', 'choice' => 'required|integer|min:0|max:5']);
        try {
            ExamService::saveAnswer($r->user(), $id, (int) $d['question_id'], (int) $d['choice']);
        } catch (HttpResponseException $e) {
            return response()->json(['ok' => false, 'message' => $this->errMsg($e)], 403);
        }
        return response()->json(['ok' => true]);
    }

    public function submit(Request $r, int $id): RedirectResponse
    {
        try {
            ExamService::submit($r->user(), $id);
        } catch (HttpResponseException $e) {
            return redirect('/student/exams')->withErrors(['err' => $this->errMsg($e)]);
        }
        return redirect("/student/exams/{$id}")->with('ok', 'Imtihon topshirildi');
    }

    // ---- guruh chati ----

    public function chats(Request $r)
    {
        return view('teacher.chats', ['groups' => collect(ChatService::groupsFor($r->user())), 'chatPrefix' => '/student']);
    }

    public function chat(Request $r, int $id)
    {
        $g = Access::chatGroup($r->user(), $id);
        return view('teacher.chat', [
            'groups' => collect(ChatService::groupsFor($r->user())),
            'group' => $g,
            'members' => ChatService::members($g),
            'chatPrefix' => '/student',
        ]);
    }
}
