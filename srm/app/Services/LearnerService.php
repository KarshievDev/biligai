<?php

namespace App\Services;

use App\Models\User;
use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Markazga bog'lanmagan foydalanuvchilar: ro'yxatdan o'tish (o'quvchi / o'qituvchi arizasi),
 * o'qituvchini tasdiqlash (SUPERADMIN) va "Darsxonam" — markaz hisoblarini bitta joyga ulash.
 */
final class LearnerService
{
    /** @return array{user: object, pending: bool} */
    public static function register(array $d): array
    {
        $phone = DbUtil::normalizePhone($d['phone']);
        if (!preg_match('/^\+\d{9,15}$/', $phone)) {
            Err::fail('BAD_PHONE', "Telefon raqami noto'g'ri");
        }
        if (AccountService::phoneTakenIndependent($phone)) {
            Err::fail('PHONE_TAKEN', "Bu telefon raqami allaqachon ro'yxatdan o'tgan. Kirish sahifasidan foydalaning", 409);
        }
        $teacher = $d['role'] === 'TEACHER';
        $uid = DB::transaction(function () use ($d, $phone, $teacher) {
            $uid = DbUtil::insert('users', [
                'center_id' => null, 'role' => $teacher ? 'TEACHER' : 'LEARNER', 'full_name' => $d['full_name'], 'phone' => $phone,
                'password' => Hash::make($d['password']), 'status' => $teacher ? 'PENDING' : 'ACTIVE', 'updated_at' => DbUtil::nowStr(),
            ]);
            if ($teacher) {
                DbUtil::insert('teacher_applications', [
                    'user_id' => $uid, 'specialty' => mb_substr((string) ($d['specialty'] ?? ''), 0, 150),
                    'about' => $d['about'] ?? null, 'experience_years' => (int) ($d['experience_years'] ?? 0), 'status' => 'PENDING',
                ]);
            }
            return $uid;
        });
        if ($teacher) {
            // Superadminlarga tasdiqlash so'rovi
            $admins = DB::table('users')->where('role', 'SUPERADMIN')->whereNull('deleted_at')->where('status', 'ACTIVE')->pluck('id')->map('intval')->all();
            Notifier::notifyMany($admins, 'TEACHER_APPLICATION', "Yangi o'qituvchi arizasi", "{$d['full_name']} — tasdiqlash kutilmoqda", ['userId' => $uid]);
        }
        return ['user' => User::query()->find($uid), 'pending' => $teacher];
    }

    // ───────── O'qituvchi arizalari (SUPERADMIN) ─────────

    public static function applications(string $status = 'PENDING'): array
    {
        return DB::table('teacher_applications as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.status', $status)->orderByDesc('a.id')->limit(300)
            ->get(['a.id', 'a.user_id', 'a.specialty', 'a.about', 'a.experience_years', 'a.status', 'a.note', 'a.created_at', 'u.full_name', 'u.phone'])
            ->all();
    }

    public static function pendingCount(): int
    {
        return DB::table('teacher_applications')->where('status', 'PENDING')->count();
    }

    public static function decide(int $actorId, int $applicationId, bool $approve, ?string $note = null): void
    {
        DB::transaction(function () use ($actorId, $applicationId, $approve, $note) {
            $a = DB::table('teacher_applications')->where('id', $applicationId)->lockForUpdate()->first();
            if (!$a || $a->status !== 'PENDING') {
                Err::fail('NOT_FOUND', "Ariza topilmadi yoki allaqachon ko'rib chiqilgan", 404);
            }
            DB::table('teacher_applications')->where('id', $applicationId)->update([
                'status' => $approve ? 'APPROVED' : 'REJECTED', 'reviewed_by' => $actorId, 'reviewed_at' => DbUtil::nowStr(),
                'note' => $note ? mb_substr($note, 0, 500) : null,
            ]);
            DB::table('users')->where('id', $a->user_id)->whereNull('center_id')->where('role', 'TEACHER')
                ->update(['status' => $approve ? 'ACTIVE' : 'REJECTED', 'updated_at' => DbUtil::nowStr()]);
            if (!$approve) {
                DB::table('api_tokens')->where('user_id', $a->user_id)->delete();
            }
        });
    }

    // ───────── Darsxonam: markaz hisoblarini ulash ─────────

    private static function requireLearner(object $owner): void
    {
        if ($owner->role !== 'LEARNER') {
            Err::fail('FORBIDDEN', "Bu bo'lim mustaqil o'quvchi hisobi uchun", 403);
        }
    }

    /** Markazdagi o'quvchi hisobini (telefon + o'sha markazdagi parol bilan) ulaydi. */
    public static function link(object $owner, string $phone, string $password): array
    {
        self::requireLearner($owner);
        $phone = DbUtil::normalizePhone($phone);
        $key = 'link:'.$owner->id;
        if (RateLimiter::tooManyAttempts($key, 8)) {
            Err::fail('RATE_LIMITED', "Juda ko'p urinish. Keyinroq qayta urining", 429);
        }
        $found = array_values(array_filter(
            AccountService::matching($phone, $password),
            fn ($u) => $u->role === 'STUDENT' && $u->center_id && SuperService::centerUsable((int) $u->center_id)
        ));
        if (!$found) {
            RateLimiter::hit($key, 600);
            Err::fail('BAD_CREDENTIALS', "Telefon yoki parol noto'g'ri (yoki bu markaz o'quvchi hisobi emas)", 401);
        }
        foreach ($found as $u) {
            DB::table('account_links')->insertOrIgnore(['owner_id' => $owner->id, 'linked_user_id' => $u->id, 'created_at' => DbUtil::nowStr()]);
        }
        return self::links($owner);
    }

    public static function unlink(object $owner, int $userId): void
    {
        DB::table('account_links')->where('owner_id', $owner->id)->where('linked_user_id', $userId)->delete();
    }

    public static function links(object $owner): array
    {
        $ids = DB::table('account_links')->where('owner_id', $owner->id)->pluck('linked_user_id')->map('intval')->all();
        return AccountService::describe($ids);
    }

    /** Ulangan markaz hisobi uchun token (mobil ilova o'sha markaz darslari/vazifalarini ochadi). */
    public static function tokenFor(object $owner, int $userId, string $deviceName = 'darsxona'): array
    {
        self::requireLearner($owner);
        if (!DB::table('account_links')->where('owner_id', $owner->id)->where('linked_user_id', $userId)->exists()) {
            Err::fail('NOT_FOUND', 'Bu hisob ulanmagan', 404);
        }
        $u = User::query()->whereNull('deleted_at')->where('status', 'ACTIVE')->find($userId);
        if (!$u || !SuperService::centerUsable($u->center_id ? (int) $u->center_id : null)) {
            Err::fail('CENTER_SUSPENDED', "Markaz faoliyati to'xtatilgan yoki obuna muddati tugagan", 403);
        }
        return \App\Http\Controllers\Api\AuthController::issueToken((int) $u->id, $deviceName) + ['user' => \App\Http\Controllers\Api\AuthController::publicUser($u)];
    }
}
