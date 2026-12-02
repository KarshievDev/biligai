<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\CourseService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Markaz admini va o'qituvchilar uchun kurslar boshqaruvi: kurs, darslar, topshiriqlar, daraja testi, narx (pullik/bepul). */
class CourseManageController extends Controller
{
    private function run(callable $fn, string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (HttpResponseException $e) {
            $msg = json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
            return back()->withErrors(['err' => $msg])->withInput();
        }
        return back()->with('ok', $ok);
    }

    private function rules(): array
    {
        return [
            'title' => 'required|string|max:255', 'summary' => 'nullable|string|max:500', 'description' => 'nullable|string|max:20000',
            'category_id' => 'nullable|integer|exists:course_categories,id', 'level' => 'required|in:ALL,BEGINNER,INTERMEDIATE,ADVANCED',
            'pricing' => 'required|in:free,paid', 'price' => 'nullable|string|max:15', 'pass_percent' => 'required|integer|min:10|max:100',
        ];
    }

    public function index(Request $r)
    {
        return view('manage.courses', ['courses' => CourseService::manageList($r->user()), 'categories' => CourseService::categories()]);
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $r->validate($this->rules());
        $id = null;
        $res = $this->run(function () use ($r, $d, &$id) {
            $id = CourseService::create($r->user(), $d);
        }, 'Kurs yaratildi');
        return $id ? redirect("/manage/courses/{$id}")->with('ok', "Kurs yaratildi. Endi darslar qo'shing va nashr qiling") : $res;
    }

    public function show(Request $r, int $id)
    {
        $c = CourseService::own($r->user(), $id);
        $lessons = \Illuminate\Support\Facades\DB::table('course_lessons as l')->where('l.course_id', $id)->orderBy('l.position')->orderBy('l.id')
            ->selectRaw('l.*, (SELECT COUNT(*) FROM lesson_tasks t WHERE t.lesson_id = l.id) AS tasks')->get();
        return view('manage.course', [
            'c' => $c, 'lessons' => $lessons, 'placement' => CourseService::placementList($id),
            'categories' => CourseService::categories(), 'students' => CourseService::students($r->user(), $id),
        ]);
    }

    public function update(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate($this->rules());
        return $this->run(fn () => CourseService::update($r->user(), $id, $d), 'Saqlandi');
    }

    public function status(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['status' => 'required|in:DRAFT,PUBLISHED,HIDDEN']);
        return $this->run(fn () => CourseService::setStatus($r->user(), $id, $d['status']), "Kurs holati o'zgardi");
    }

    public function destroy(Request $r, int $id): RedirectResponse
    {
        try {
            CourseService::delete($r->user(), $id);
        } catch (HttpResponseException $e) {
            return back()->withErrors(['err' => json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik']);
        }
        return redirect('/manage/courses')->with('ok', "Kurs o'chirildi");
    }

    // ───── Darslar ─────

    private function lessonRules(): array
    {
        return [
            'title' => 'required|string|max:255', 'level' => 'required|in:ALL,BEGINNER,INTERMEDIATE,ADVANCED',
            'content' => 'nullable|string|max:100000', 'video_url' => 'nullable|string|max:500',
        ];
    }

    public function addLesson(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate($this->lessonRules());
        $d['is_preview'] = $r->boolean('is_preview');
        $lid = null;
        $res = $this->run(function () use ($r, $id, $d, &$lid) {
            $lid = CourseService::addLesson($r->user(), $id, $d);
        }, "Dars qo'shildi");
        return $lid ? redirect("/manage/lessons/{$lid}")->with('ok', "Dars qo'shildi. Endi topshiriqlar qo'shing") : $res;
    }

    public function lesson(Request $r, int $lid)
    {
        $l = CourseService::ownLesson($r->user(), $lid);
        return view('manage.lesson', ['l' => $l, 'c' => CourseService::own($r->user(), (int) $l->course_id), 'tasks' => CourseService::lessonTasks($lid)]);
    }

    public function updateLesson(Request $r, int $lid): RedirectResponse
    {
        $d = $r->validate($this->lessonRules());
        $d['is_preview'] = $r->boolean('is_preview');
        return $this->run(fn () => CourseService::updateLesson($r->user(), $lid, $d), 'Saqlandi');
    }

    public function deleteLesson(Request $r, int $lid): RedirectResponse
    {
        $l = CourseService::ownLesson($r->user(), $lid);
        try {
            CourseService::deleteLesson($r->user(), $lid);
        } catch (HttpResponseException $e) {
            return back()->withErrors(['err' => json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik']);
        }
        return redirect("/manage/courses/{$l->course_id}")->with('ok', "Dars o'chirildi");
    }

    public function moveLesson(Request $r, int $lid): RedirectResponse
    {
        $d = $r->validate(['dir' => 'required|in:up,down']);
        return $this->run(fn () => CourseService::moveLesson($r->user(), $lid, $d['dir'] === 'up' ? -1 : 1), 'Tartib yangilandi');
    }

    // ───── Topshiriqlar ─────

    public function addTask(Request $r, int $lid): RedirectResponse
    {
        $d = $r->validate([
            'kind' => 'required|in:QUIZ,TEXT', 'prompt' => 'required|string|max:5000', 'options' => 'nullable|array|max:6', 'options.*' => 'nullable|string|max:500',
            'correct_index' => 'nullable|integer|min:0|max:5', 'explanation' => 'nullable|string|max:2000',
        ]);
        return $this->run(fn () => CourseService::addTask($r->user(), $lid, $d), "Topshiriq qo'shildi");
    }

    public function importTasks(Request $r, int $lid): RedirectResponse
    {
        $d = $r->validate(['raw' => 'required|string|max:200000']);
        $res = null;
        $back = $this->run(function () use ($r, $lid, $d, &$res) {
            $res = CourseService::importTasks($r->user(), $lid, $d['raw']);
        }, '');
        return $res ? $this->importResult($res) : $back;
    }

    public function deleteTask(Request $r, int $lid, int $task): RedirectResponse
    {
        return $this->run(fn () => CourseService::deleteTask($r->user(), $lid, $task), "Topshiriq o'chirildi");
    }

    // ───── Daraja aniqlash testi ─────

    public function importPlacement(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['raw' => 'required|string|max:200000', 'level' => 'required|integer|in:1,2,3']);
        $res = null;
        $back = $this->run(function () use ($r, $id, $d, &$res) {
            $res = CourseService::importPlacement($r->user(), $id, (int) $d['level'], $d['raw']);
        }, '');
        return $res ? $this->importResult($res) : $back;
    }

    public function deletePlacement(Request $r, int $id, int $q): RedirectResponse
    {
        return $this->run(fn () => CourseService::deletePlacement($r->user(), $id, $q), "Savol o'chirildi");
    }

    private function importResult(array $res): RedirectResponse
    {
        $b = back();
        if ($res['added'] > 0) {
            $b = $b->with('ok', "{$res['added']} ta savol qo'shildi");
        }
        return $res['errors'] ? $b->withErrors($res['errors']) : $b;
    }
}
