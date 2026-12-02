<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LessonService;
use App\Services\LockService;
use App\Services\TeachingService;
use App\Support\DbUtil;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** O'qituvchi/admin: jonli dars oqimi (veb va mobil bir xil endpointlar). */
class TeacherController extends Controller
{
    public function lessons(Request $r): JsonResponse
    {
        $u = $r->user();
        $tz = Settings::timezone((int) $u->center_id);
        $day = $r->query('date') ? Carbon::parse($r->query('date'), $tz) : Carbon::now($tz);
        $from = $day->copy()->startOfDay()->utc()->format('Y-m-d H:i:s');
        $to = $day->copy()->endOfDay()->utc()->format('Y-m-d H:i:s');
        $q = DB::table('lessons as l')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->leftJoin('lesson_sessions as s', 's.lesson_id', '=', 'l.id')
            ->where('l.center_id', $u->center_id)->whereBetween('l.planned_start_at', [$from, $to])->orderBy('l.planned_start_at');
        if ($u->role === 'TEACHER') $q->where('l.teacher_id', $u->id);
        return response()->json($q->get(['l.id', 'l.planned_start_at', 'l.planned_end_at', 'l.status', 'g.id as group_id', 'g.name as group_name', 's.id as session_id', 's.status as session_status'])
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'plannedStartAt' => DbUtil::iso($l->planned_start_at), 'plannedEndAt' => DbUtil::iso($l->planned_end_at), 'status' => $l->status,
                'group' => ['id' => (int) $l->group_id, 'name' => $l->group_name],
                'session' => $l->session_id ? ['id' => (int) $l->session_id, 'status' => $l->session_status] : null,
            ]));
    }

    public function lesson(Request $r, int $id): JsonResponse
    {
        $l = LessonService::ownLesson($r->user(), $id);
        $g = DB::table('groups')->where('id', $l->group_id)->first(['id', 'name']);
        $s = DB::table('lesson_sessions')->where('lesson_id', $id)->first(['id', 'status']);
        return response()->json([
            'id' => (int) $l->id, 'status' => $l->status, 'plannedStartAt' => DbUtil::iso($l->planned_start_at), 'plannedEndAt' => DbUtil::iso($l->planned_end_at),
            'group' => ['id' => (int) $g->id, 'name' => $g->name], 'session' => $s ? ['id' => (int) $s->id, 'status' => $s->status] : null,
        ]);
    }

    public function captureNonce(Request $r, int $id): JsonResponse
    {
        return response()->json(LessonService::captureNonce($r->user(), $id));
    }

    public function start(Request $r, int $id): JsonResponse
    {
        $r->validate(['photo' => 'required|file|max:8192', 'captureNonce' => 'required|string|max:64', 'clientMeta' => 'nullable|string|max:4000']);
        $meta = json_decode((string) $r->input('clientMeta', '{}'), true);
        return response()->json(LessonService::start($r->user(), $id, $r->file('photo'), (string) $r->input('captureNonce'), is_array($meta) ? $meta : []));
    }

    public function monitor(Request $r, int $id): JsonResponse
    {
        return response()->json(LessonService::monitor($r->user(), $id));
    }

    public function qr(Request $r, int $id): JsonResponse
    {
        LessonService::ownSession($r->user(), $id);
        return response()->json(LessonService::currentQr($id));
    }

    public function attendance(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['items' => 'required|array|max:500', 'items.*.studentId' => 'required|integer', 'items.*.status' => 'required|in:PRESENT,ABSENT,LATE', 'items.*.note' => 'nullable|string|max:500']);
        return response()->json(['updated' => LessonService::setAttendance($r->user(), $id, $d['items'])]);
    }

    public function end(Request $r, int $id): JsonResponse
    {
        return response()->json(LessonService::endSession($id, $r->user(), in_array($r->user()->role, ['ADMIN', 'DIRECTOR'], true) ? 'ADMIN' : 'TEACHER'));
    }

    public function overrideSession(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['reason' => 'required|string|min:3|max:300', 'studentIds' => 'nullable|array', 'studentIds.*' => 'integer']);
        return response()->json(['unlocked' => LockService::override($r->user(), $id, isset($d['studentIds']) ? array_map('intval', $d['studentIds']) : null, $d['reason'])]);
    }

    public function overrideLock(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['reason' => 'required|string|min:3|max:300']);
        return response()->json(['unlocked' => LockService::overrideOne($r->user(), $id, $d['reason'])]);
    }

    public function offlineCode(Request $r, int $id): JsonResponse
    {
        return response()->json(LockService::offlineCodeFor($r->user(), $id));
    }

    // ---- guruh, ish reja, baho, vazifa ----

    public function groups(Request $r): JsonResponse
    {
        return response()->json(TeachingService::groups($r->user()));
    }

    public function group(Request $r, int $id): JsonResponse
    {
        return response()->json(TeachingService::groupDetail($r->user(), $id));
    }

    public function addTopic(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:2000']);
        return response()->json(TeachingService::addTopic($r->user(), $id, $d['title'], $d['description'] ?? null), 201);
    }

    public function topicStatus(Request $r, int $id, int $topicId): JsonResponse
    {
        $d = $r->validate(['status' => 'required|in:PLANNED,DONE,SKIPPED']);
        TeachingService::setTopicStatus($r->user(), $id, $topicId, $d['status']);
        return response()->json(['ok' => true]);
    }

    public function addGrade(Request $r): JsonResponse
    {
        $d = $r->validate([
            'groupId' => 'required|integer', 'studentId' => 'required|integer',
            'kind' => 'required|in:ACTIVITY,HOMEWORK,EXAM',
            'score' => 'required|numeric|min:0', 'maxScore' => 'required|numeric|min:1',
            'comment' => 'nullable|string|max:1000',
        ]);
        return response()->json(
            TeachingService::addGrade($r->user(), (int) $d['groupId'], (int) $d['studentId'], $d['kind'], (float) $d['score'], (float) $d['maxScore'], $d['comment'] ?? null),
            201
        );
    }

    public function addHomework(Request $r, int $id): JsonResponse
    {
        $d = $r->validate([
            'title' => 'required|string|max:255', 'description' => 'nullable|string|max:5000',
            'kind' => 'required|in:TEXT,FILE', 'dueAt' => 'required|date',
            'maxScore' => 'required|numeric|min:1|max:1000',
            'studentIds' => 'nullable|array', 'studentIds.*' => 'integer',
        ]);
        return response()->json(
            TeachingService::addHomework($r->user(), $id, $d['title'], $d['description'] ?? null, $d['kind'], $d['dueAt'], (float) $d['maxScore'], array_map('intval', $d['studentIds'] ?? [])),
            201
        );
    }

    public function gradeSubmission(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['score' => 'required|numeric|min:0', 'comment' => 'nullable|string|max:1000']);
        return response()->json(TeachingService::gradeSubmission($r->user(), $id, (float) $d['score'], $d['comment'] ?? null));
    }
}
