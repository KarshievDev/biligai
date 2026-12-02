<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ApiAuth;
use App\Services\CourseService;
use App\Services\LearnerService;
use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Ommaviy katalog, o'rganish (daraja testi, darsliklar, topshiriqlar), ro'yxatdan o'tish va Darsxonam. */
class CourseController extends Controller
{
    // ───── Ommaviy (token shart emas) ─────

    public function home(): JsonResponse
    {
        return response()->json(CourseService::home());
    }

    public function categories(): JsonResponse
    {
        return response()->json(['items' => CourseService::categories()]);
    }

    public function courses(Request $r): JsonResponse
    {
        $d = $r->validate([
            'q' => 'nullable|string|max:100', 'categoryId' => 'nullable|integer', 'price' => 'nullable|in:free,paid',
            'level' => 'nullable|in:BEGINNER,INTERMEDIATE,ADVANCED', 'centerId' => 'nullable|integer',
            'sort' => 'nullable|in:new,popular,price_asc,price_desc', 'page' => 'nullable|integer|min:1', 'limit' => 'nullable|integer|min:1|max:50',
        ]);
        return response()->json(CourseService::search($d));
    }

    public function course(Request $r, int $id): JsonResponse
    {
        return response()->json(CourseService::detail($id, ApiAuth::optionalUser($r)));
    }

    // ───── Ro'yxatdan o'tish ─────

    public function register(Request $r): JsonResponse
    {
        $d = $r->validate([
            'fullName' => 'required|string|min:3|max:120', 'phone' => 'required|string|max:32',
            'password' => 'required|string|min:8|max:200', 'role' => 'required|in:LEARNER,TEACHER',
            'specialty' => 'required_if:role,TEACHER|nullable|string|max:150', 'about' => 'nullable|string|max:2000',
            'experienceYears' => 'nullable|integer|min:0|max:60',
        ]);
        $key = 'register:'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            Err::fail('RATE_LIMITED', "Juda ko'p urinish. Keyinroq qayta urining", 429);
        }
        RateLimiter::hit($key, 3600);
        $res = LearnerService::register([
            'full_name' => $d['fullName'], 'phone' => $d['phone'], 'password' => $d['password'], 'role' => $d['role'],
            'specialty' => $d['specialty'] ?? null, 'about' => $d['about'] ?? null, 'experience_years' => $d['experienceYears'] ?? 0,
        ]);
        if ($res['pending']) {
            return response()->json(['pending' => true, 'message' => "Arizangiz qabul qilindi. Administrator tasdiqlagach hisobingiz faollashadi"], 202);
        }
        $u = $res['user'];
        return response()->json(AuthController::issueToken((int) $u->id, $r->input('deviceName', 'mobile')) + ['user' => AuthController::publicUser($u), 'pending' => false], 201);
    }

    // ───── Yozilish va to'lov ─────

    public function enroll(Request $r, int $id): JsonResponse
    {
        return response()->json(['enrollment' => CourseService::enroll($r->user(), $id)]);
    }

    public function checkout(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['provider' => 'nullable|in:CLICK,PAYME,DEMO']);
        return response()->json(CourseService::checkout($r->user(), $id, $d['provider'] ?? 'DEMO'));
    }

    /** Demo to'lov (faqat BILLING_DEMO=true). TODO(payments): haqiqiy Click/Payme callback. */
    public function confirmDemo(Request $r, int $id): JsonResponse
    {
        return response()->json(['enrollment' => CourseService::confirmDemo($r->user(), $id)]);
    }

    // ───── Daraja ─────

    public function placement(Request $r, int $id): JsonResponse
    {
        return response()->json(['questions' => CourseService::placementQuestions($r->user(), $id)]);
    }

    public function submitPlacement(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['answers' => 'required|array|max:200', 'answers.*' => 'nullable|integer|min:0|max:10']);
        return response()->json(CourseService::submitPlacement($r->user(), $id, $d['answers']));
    }

    public function setLevel(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['level' => 'required|in:BEGINNER,INTERMEDIATE,ADVANCED']);
        return response()->json(['enrollment' => CourseService::setLevel($r->user(), $id, $d['level'])]);
    }

    // ───── O'rganish ─────

    public function myCourses(Request $r): JsonResponse
    {
        return response()->json(['items' => CourseService::myCourses($r->user())]);
    }

    public function learn(Request $r, int $id): JsonResponse
    {
        return response()->json(CourseService::learn($r->user(), $id));
    }

    public function lesson(Request $r, int $id): JsonResponse
    {
        return response()->json(CourseService::lesson($r->user(), $id));
    }

    public function submitLesson(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['answers' => 'nullable|array|max:100', 'answers.*' => 'nullable']);
        $answers = [];
        foreach ((array) ($d['answers'] ?? []) as $k => $v) {
            if (is_int($v) || is_string($v)) {
                $answers[$k] = $v;
            }
        }
        return response()->json(CourseService::submitLesson($r->user(), $id, $answers));
    }

    // ───── Darsxonam ─────

    public function darsxona(Request $r): JsonResponse
    {
        $u = $r->user();
        return response()->json([
            'courses' => CourseService::myCourses($u),
            'centers' => $u->role === 'LEARNER' ? LearnerService::links($u) : [],
            'canLink' => $u->role === 'LEARNER',
        ]);
    }

    public function link(Request $r): JsonResponse
    {
        $d = $r->validate(['phone' => 'required|string|max:32', 'password' => 'required|string|max:200']);
        return response()->json(['centers' => LearnerService::link($r->user(), $d['phone'], $d['password'])]);
    }

    public function unlink(Request $r, int $userId): JsonResponse
    {
        LearnerService::unlink($r->user(), $userId);
        return response()->json(['ok' => true]);
    }

    public function centerToken(Request $r, int $userId): JsonResponse
    {
        return response()->json(LearnerService::tokenFor($r->user(), $userId, (string) $r->input('deviceName', 'darsxona')));
    }
}
