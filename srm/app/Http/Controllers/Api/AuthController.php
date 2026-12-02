<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public static function issueToken(int $userId, string $name = 'mobile'): array
    {
        $raw = bin2hex(random_bytes(32));
        $exp = DbUtil::now()->addDays((int) config('focus.token_ttl_days'));
        DbUtil::insert('api_tokens', ['user_id' => $userId, 'token_hash' => hash('sha256', $raw), 'name' => $name, 'expires_at' => $exp->format('Y-m-d H:i:s')]);
        return ['token' => $raw, 'expiresAt' => $exp->toIso8601ZuluString()];
    }

    public static function publicUser(object $u): array
    {
        return ['id' => (int) $u->id, 'role' => $u->role, 'fullName' => $u->full_name, 'phone' => $u->phone, 'locale' => $u->locale, 'centerId' => $u->center_id ? (int) $u->center_id : null];
    }

    public function login(Request $r): JsonResponse
    {
        $d = $r->validate(['phone' => 'required|string|max:32', 'password' => 'required|string|max:200']);
        $phone = DbUtil::normalizePhone($d['phone']);
        $key = 'login:'.$phone.'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Err::fail('RATE_LIMITED', 'Juda ko\'p urinish. Bir necha daqiqadan keyin qayta urining', 429);
        }
        // Bir telefon bir nechta markazda bo'lishi mumkin (har biri alohida hisob)
        $accounts = array_values(array_filter(
            \App\Services\AccountService::matching($phone, $d['password']),
            fn ($a) => $a->role !== 'SUPERADMIN'
        ));
        if (!$accounts) {
            $pending = \App\Services\AccountService::pendingState($phone, $d['password']);
            if ($pending === 'PENDING') {
                Err::fail('TEACHER_PENDING', "Arizangiz ko'rib chiqilmoqda. Administrator tasdiqlagach xabar beramiz", 403);
            }
            if ($pending === 'REJECTED') {
                Err::fail('TEACHER_REJECTED', "Arizangiz rad etilgan. Qo'llab-quvvatlashga murojaat qiling", 403);
            }
            RateLimiter::hit($key, 300);
            Err::fail('BAD_CREDENTIALS', 'Telefon yoki parol noto\'g\'ri', 401);
        }
        $wanted = (int) $r->input('userId', 0);
        if ($wanted) {
            $accounts = array_values(array_filter($accounts, fn ($a) => (int) $a->id === $wanted));
            if (!$accounts) {
                Err::fail('BAD_CREDENTIALS', 'Bu hisob topilmadi', 401);
            }
        }
        if (count($accounts) > 1) {
            // Mijoz tanlangan `userId` bilan qayta so'rov yuboradi (parol qayta kiritiladi)
            return response()->json([
                'chooseAccount' => true,
                'accounts' => \App\Services\AccountService::describe(array_map(fn ($a) => (int) $a->id, $accounts)),
            ]);
        }
        $u = $accounts[0];
        if ($u->role === 'SUPERADMIN') {
            Err::fail('FORBIDDEN', 'Superadmin faqat veb-panel orqali kiradi', 403);
        }
        if (!\App\Services\AccountService::isIndependent($u) && !\App\Services\SuperService::centerUsable($u->center_id ? (int) $u->center_id : null)) {
            Err::fail('CENTER_SUSPENDED', "Markaz faoliyati to'xtatilgan yoki obuna muddati tugagan", 403);
        }
        RateLimiter::clear($key);
        DB::table('users')->where('id', $u->id)->update(['last_login_at' => DbUtil::nowStr()]);
        return response()->json(self::issueToken($u->id, $r->input('deviceName', 'mobile')) + ['user' => self::publicUser($u)]);
    }

    public function logout(Request $r): JsonResponse
    {
        DB::table('api_tokens')->where('token_hash', hash('sha256', (string) $r->bearerToken()))->delete();
        return response()->json(['ok' => true]);
    }

    public function changePassword(Request $r): JsonResponse
    {
        $d = $r->validate(['oldPassword' => 'required|string', 'newPassword' => 'required|string|min:8|max:200']);
        $u = $r->user();
        if (!Hash::check($d['oldPassword'], $u->password)) {
            Err::fail('BAD_CREDENTIALS', 'Eski parol noto\'g\'ri', 401);
        }
        DB::table('users')->where('id', $u->id)->update(['password' => Hash::make($d['newPassword']), 'password_enc' => null, 'updated_at' => DbUtil::nowStr()]);
        DB::table('api_tokens')->where('user_id', $u->id)->where('token_hash', '!=', hash('sha256', (string) $r->bearerToken()))->delete();
        return response()->json(['ok' => true]);
    }

    public function me(Request $r): JsonResponse
    {
        return response()->json(self::publicUser($r->user()));
    }

    public function time(): JsonResponse
    {
        return response()->json(['serverTimeMs' => DbUtil::nowMs()]);
    }
}
