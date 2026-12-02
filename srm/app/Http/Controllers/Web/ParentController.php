<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\ParentController as ApiParent;
use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Services\ExamService;
use App\Services\StudentService;
use App\Services\Views;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ParentController extends Controller
{
    public function index(Request $r)
    {
        return view('parent.index', ['kids' => DB::table('parent_student as p')->join('users as u', 'u.id', '=', 'p.student_id')
            ->where('p.parent_id', $r->user()->id)->get(['u.id', 'u.full_name', 'p.relation'])]);
    }

    public function child(Request $r, int $id)
    {
        Access::parentChild($r->user(), $id);
        $tab = $r->query('tab', 'attendance');
        $data = ['id' => $id, 'tab' => $tab, 'name' => DB::table('users')->where('id', $id)->value('full_name'), 'status' => Views::childStatus($id)];
        if ($tab === 'attendance') {
            $data['summary'] = Views::attendancePercent($id);
            $data['rows'] = DB::table('attendance as a')->join('lessons as l', 'l.id', '=', 'a.lesson_id')->join('groups as g', 'g.id', '=', 'l.group_id')
                ->where('a.student_id', $id)->orderByDesc('a.marked_at')->limit(200)->get(['a.*', 'l.planned_start_at', 'g.name as group_name']);
        } elseif ($tab === 'profile') {
            $student = DB::table('users')->where('id', $id)->first();
            $data['analytics'] = StudentService::analytics($student);
        } elseif ($tab === 'grades') {
            $data['grades'] = DB::table('grades')->where('student_id', $id)->orderByDesc('graded_at')->limit(200)->get();
        } elseif ($tab === 'homework') {
            $data['homeworks'] = Views::homeworks($id);
        } else {
            $data['contacts'] = DB::table('whitelist_contacts')->where('student_id', $id)->where('status', '!=', 'REMOVED')->get();
        }
        return view('parent.child', $data);
    }

    /** Veb-sahifadagi "hozirgi holat" bloki uchun JSON (har 10 soniyada so'raladi). */
    public function statusJson(Request $r, int $id)
    {
        Access::parentChild($r->user(), $id);
        return response()->json(Views::childStatus($id));
    }

    public function childExam(Request $r, int $id, int $examId)
    {
        Access::parentChild($r->user(), $id);
        $s = DB::table('users')->where('id', $id)->first();
        abort_if(!$s, 404);
        return view('student.result', ExamService::submittedResultForStudent((int) $s->id, (int) $s->center_id, $examId) + [
            'backUrl' => "/parent/children/{$id}?tab=profile", 'backLabel' => $s->full_name, 'profileUrl' => null,
        ]);
    }

    public function requests(Request $r)
    {
        $kids = Access::childIds((int) $r->user()->id);
        return view('parent.requests', [
            'reqs' => DB::table('whitelist_contacts')->whereIn('student_id', $kids ?: [0])->where('status', 'PENDING_PARENT')->get()
                ->map(fn ($c) => (object) ['id' => $c->id, 'label' => $c->label, 'phone' => Crypt::decryptString($c->phone_enc), 'student_id' => $c->student_id]),
            'names' => DB::table('users')->whereIn('id', $kids ?: [0])->pluck('full_name', 'id'),
        ]);
    }

    public function decide(Request $r, int $id, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['approve', 'reject'], true), 404);
        ApiParent::decideContact($r->user(), $id, $action === 'approve');
        return back()->with('ok', 'Saqlandi');
    }
}
