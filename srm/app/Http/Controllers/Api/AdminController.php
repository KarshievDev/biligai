<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminService;
use App\Support\DbUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    private function cid(Request $r): int { return (int) $r->user()->center_id; }

    public function dashboard(Request $r): JsonResponse
    {
        return response()->json(AdminService::dashboard($this->cid($r)));
    }

    public function users(Request $r): JsonResponse
    {
        return response()->json(AdminService::users($this->cid($r), $r->query('role'), $r->query('q')));
    }

    public function storeUser(Request $r): JsonResponse
    {
        $d = $r->validate([
            'role' => 'required|in:ADMIN,TEACHER,STUDENT,PARENT',
            'fullName' => 'required|string|max:255',
            'phone' => 'required|string|max:32',
            'password' => 'required|string|min:8|max:200',
            'studentCode' => 'nullable|string|max:32',
        ]);
        return response()->json(AdminService::createUser($this->cid($r), $d), 201);
    }

    public function toggleUser(Request $r, int $id): JsonResponse
    {
        return response()->json(AdminService::toggleUser($this->cid($r), (int) $r->user()->id, $id));
    }

    public function resetPassword(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['password' => 'required|string|min:8|max:200']);
        AdminService::resetPassword($this->cid($r), (int) $r->user()->id, $id, $d['password']);
        return response()->json(['ok' => true]);
    }

    public function linkParent(Request $r, int $studentId): JsonResponse
    {
        $d = $r->validate(['parentId' => 'required|integer', 'relation' => 'required|in:FATHER,MOTHER,GUARDIAN,OTHER']);
        AdminService::linkParent($this->cid($r), $studentId, (int) $d['parentId'], $d['relation']);
        return response()->json(['ok' => true]);
    }

    public function catalog(Request $r): JsonResponse
    {
        return response()->json(AdminService::catalog($this->cid($r)));
    }

    public function storeSubject(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => 'required|string|max:255']);
        $id = DbUtil::insert('subjects', ['center_id' => $this->cid($r), 'name' => $d['name']]);
        return response()->json(['id' => $id, 'name' => $d['name']], 201);
    }

    public function storeRoom(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => 'required|string|max:255']);
        $id = DbUtil::insert('rooms', ['center_id' => $this->cid($r), 'name' => $d['name']]);
        return response()->json(['id' => $id, 'name' => $d['name']], 201);
    }

    public function groups(Request $r): JsonResponse
    {
        return response()->json(AdminService::groups($this->cid($r)));
    }

    public function storeGroup(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'subjectId' => 'required|integer', 'teacherId' => 'required|integer', 'roomId' => 'nullable|integer']);
        return response()->json(AdminService::createGroup($this->cid($r), $d), 201);
    }

    public function group(Request $r, int $id): JsonResponse
    {
        return response()->json(AdminService::groupDetail($this->cid($r), $id));
    }

    public function syncStudents(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['studentIds' => 'present|array', 'studentIds.*' => 'integer']);
        return response()->json(['count' => AdminService::syncGroupStudents($this->cid($r), $id, array_map('intval', $d['studentIds']))]);
    }

    public function addSlot(Request $r, int $id): JsonResponse
    {
        $d = $r->validate([
            'weekday' => 'required|integer|between:1,7',
            'startTime' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'endTime' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'validFrom' => 'required|date',
        ]);
        return response()->json(AdminService::addSlot($this->cid($r), $id, $d), 201);
    }

    public function generateLessons(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        return response()->json(['created' => AdminService::generateLessons($this->cid($r), $id, $d['from'], $d['to'])]);
    }

    public function exams(Request $r): JsonResponse
    {
        return response()->json(AdminService::exams($this->cid($r)));
    }

    public function storeExam(Request $r): JsonResponse
    {
        $d = $r->validate([
            'groupId' => 'required|integer', 'title' => 'required|string|max:255',
            'topics' => 'nullable|string|max:2000', 'scheduledAt' => 'required|date',
            'durationMin' => 'required|integer|min:10|max:600',
        ]);
        return response()->json(AdminService::createExam($this->cid($r), $d), 201);
    }

    public function devices(Request $r): JsonResponse
    {
        return response()->json(AdminService::devices($this->cid($r)));
    }

    public function auditLogs(Request $r): JsonResponse
    {
        return response()->json(AdminService::auditLogs($this->cid($r)));
    }
}
