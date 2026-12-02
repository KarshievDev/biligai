<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Services\Notifier;
use App\Services\Views;
use App\Support\DbUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ParentController extends Controller
{
    public function children(Request $r): JsonResponse
    {
        return response()->json(DB::table('parent_student as p')->join('users as u', 'u.id', '=', 'p.student_id')
            ->where('p.parent_id', $r->user()->id)->get(['u.id', 'u.full_name', 'p.relation'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'fullName' => $c->full_name, 'relation' => $c->relation]));
    }

    private function child(Request $r, int $id): int
    {
        Access::parentChild($r->user(), $id);
        return $id;
    }

    public function status(Request $r, int $id): JsonResponse { return response()->json(Views::childStatus($this->child($r, $id))); }

    public function attendance(Request $r, int $id): JsonResponse
    {
        $this->child($r, $id);
        $rows = DB::table('attendance as a')->join('lessons as l', 'l.id', '=', 'a.lesson_id')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->where('a.student_id', $id)->orderByDesc('a.marked_at')->limit(200)
            ->get(['a.id', 'a.status', 'a.source', 'a.marked_at', 'l.planned_start_at', 'g.name as group_name']);
        return response()->json(['summary' => Views::attendancePercent($id), 'rows' => $rows->map(fn ($x) => [
            'id' => (int) $x->id, 'status' => $x->status, 'source' => $x->source, 'markedAt' => DbUtil::iso($x->marked_at),
            'lessonStartAt' => DbUtil::iso($x->planned_start_at), 'group' => $x->group_name])]);
    }

    public function grades(Request $r, int $id): JsonResponse
    {
        $this->child($r, $id);
        return response()->json(DB::table('grades')->where('student_id', $id)->orderByDesc('graded_at')->limit(200)->get()->map(fn ($g) => [
            'id' => (int) $g->id, 'kind' => $g->kind, 'score' => (float) $g->score, 'maxScore' => (float) $g->max_score, 'comment' => $g->comment, 'gradedAt' => DbUtil::iso($g->graded_at)]));
    }

    public function homeworks(Request $r, int $id): JsonResponse { return response()->json(Views::homeworks($this->child($r, $id))); }
    public function exams(Request $r, int $id): JsonResponse { return response()->json(Views::exams($this->child($r, $id))); }

    public function contacts(Request $r, int $id): JsonResponse
    {
        $this->child($r, $id);
        return response()->json(DB::table('whitelist_contacts')->where('student_id', $id)->where('status', '!=', 'REMOVED')->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'label' => $c->label, 'status' => $c->status]));
    }

    public function requests(Request $r): JsonResponse
    {
        $kids = Access::childIds((int) $r->user()->id);
        return response()->json(DB::table('whitelist_contacts')->whereIn('student_id', $kids ?: [0])->where('status', 'PENDING_PARENT')->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'studentId' => (int) $c->student_id, 'label' => $c->label, 'phone' => Crypt::decryptString($c->phone_enc)]));
    }

    public function decide(Request $r, int $id, bool $approve): JsonResponse
    {
        self::decideContact($r->user(), $id, $approve);
        return response()->json(['ok' => true]);
    }

    public function approve(Request $r, int $id): JsonResponse { return $this->decide($r, $id, true); }
    public function reject(Request $r, int $id): JsonResponse { return $this->decide($r, $id, false); }

    public static function decideContact(object $parent, int $id, bool $approve): void
    {
        $c = DB::table('whitelist_contacts')->where('id', $id)->first();
        abort_if(!$c, 404);
        $link = Access::parentChild($parent, (int) $c->student_id);
        abort_if(!$link->can_approve_contacts, 403);
        DB::table('whitelist_contacts')->where('id', $id)->update([
            'status' => $approve ? 'APPROVED' : 'REJECTED', 'approved_by' => $parent->id, 'approved_at' => DbUtil::nowStr(),
        ]);
        Notifier::notify((int) $c->student_id, $approve ? 'CONTACT_APPROVED' : 'CONTACT_REJECTED', 'Kontakt so\'rovi',
            $approve ? "{$c->label} tasdiqlandi." : "{$c->label} rad etildi.");
    }
}
