<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** SUPERADMIN: o'quv markazlarini (tenant) boshqarish. */
final class SuperService
{
    /** Markaz hozir ishlay oladimi (faol va obuna muddati o'tmagan)? */
    public static function centerUsable(?int $centerId): bool
    {
        if (!$centerId) {
            return false;
        }
        $c = DB::table('centers')->where('id', $centerId)->first(['status', 'valid_until']);
        if (!$c || $c->status !== 'ACTIVE') {
            return false;
        }
        return !$c->valid_until || $c->valid_until >= DbUtil::now()->format('Y-m-d');
    }

    /** 'ok' | 'expired' (obuna tugagan) | 'suspended' (to'xtatilgan) | 'none' */
    public static function centerState(?int $centerId): string
    {
        if (!$centerId) {
            return 'none';
        }
        $c = DB::table('centers')->where('id', $centerId)->first(['status', 'valid_until']);
        if (!$c) {
            return 'none';
        }
        if ($c->status !== 'ACTIVE') {
            return 'suspended';
        }
        return ($c->valid_until && $c->valid_until < DbUtil::now()->format('Y-m-d')) ? 'expired' : 'ok';
    }

    public static function centers(?string $search = null): array
    {
        $q = DB::table('centers as c')->orderByDesc('c.id')
            ->selectRaw("c.*, (SELECT COUNT(*) FROM users u WHERE u.center_id = c.id AND u.deleted_at IS NULL AND u.role = 'STUDENT') students,
                (SELECT COUNT(*) FROM users u WHERE u.center_id = c.id AND u.deleted_at IS NULL AND u.role = 'TEACHER') teachers,
                (SELECT COUNT(*) FROM users u WHERE u.center_id = c.id AND u.deleted_at IS NULL) users_total");
        if ($s = trim((string) $search)) {
            $q->where('c.name', 'like', "%{$s}%");
        }
        return $q->limit(500)->get()->all();
    }

    public static function center(int $id): object
    {
        $c = DB::table('centers')->where('id', $id)->first();
        if (!$c) {
            Err::fail('NOT_FOUND', 'Markaz topilmadi', 404);
        }
        return $c;
    }

    public static function centerUsers(int $centerId): array
    {
        return DB::table('users')->where('center_id', $centerId)->whereNull('deleted_at')
            ->whereIn('role', ['DIRECTOR', 'ADMIN'])->orderBy('role')->orderBy('full_name')->get()->all();
    }

    public static function counts(int $centerId): array
    {
        $rows = DB::table('users')->where('center_id', $centerId)->whereNull('deleted_at')
            ->selectRaw('role, COUNT(*) n')->groupBy('role')->pluck('n', 'role');
        $out = [];
        foreach (['DIRECTOR', 'ADMIN', 'TEACHER', 'STUDENT', 'PARENT'] as $r) {
            $out[$r] = (int) ($rows[$r] ?? 0);
        }
        $out['GROUPS'] = DB::table('groups')->where('center_id', $centerId)->whereNull('deleted_at')->count();
        return $out;
    }

    /** Markaz + birinchi direktor (yoki admin) bitta tranzaksiyada. */
    public static function createCenter(?int $actorId, array $d): int
    {
        $phone = DbUtil::normalizePhone($d['owner_phone']);
        if (!preg_match('/^\+\d{9,15}$/', $phone)) {
            Err::fail('BAD_PHONE', "Telefon raqami noto'g'ri");
        }
        if (AccountService::phoneTaken($phone, null)) {
            Err::fail('PHONE_TAKEN', 'Bu telefon band');
        }
        return DB::transaction(function () use ($actorId, $d, $phone) {
            $cid = DbUtil::insert('centers', [
                'name' => $d['name'], 'timezone' => $d['timezone'] ?? 'Asia/Tashkent', 'status' => 'ACTIVE',
                'phone' => $d['phone'] ?? null, 'address' => $d['address'] ?? null,
                'valid_until' => $d['valid_until'] ?? null, 'note' => $d['note'] ?? null,
                'updated_at' => DbUtil::nowStr(),
            ]);
            $uid = DbUtil::insert('users', [
                'center_id' => $cid, 'role' => $d['owner_role'], 'full_name' => $d['owner_name'], 'phone' => $phone,
                'password' => Hash::make($d['owner_password']), 'updated_at' => DbUtil::nowStr(),
            ]);
            DbUtil::audit($cid, $actorId, 'CENTER_CREATED', 'Center', $cid, ['owner' => $uid]);
            return $cid;
        });
    }

    public static function updateCenter(int $actorId, int $id, array $d): void
    {
        self::center($id);
        DB::table('centers')->where('id', $id)->update([
            'name' => $d['name'], 'timezone' => $d['timezone'], 'phone' => $d['phone'] ?? null,
            'address' => $d['address'] ?? null, 'valid_until' => $d['valid_until'] ?? null,
            'note' => $d['note'] ?? null, 'updated_at' => DbUtil::nowStr(),
        ]);
        DbUtil::audit($id, $actorId, 'CENTER_UPDATED', 'Center', $id);
    }

    /** Markazni to'xtatish/faollashtirish. To'xtatilganda barcha tokenlar o'chadi. */
    public static function toggleCenter(int $actorId, int $id): string
    {
        $c = self::center($id);
        $next = $c->status === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE';
        DB::table('centers')->where('id', $id)->update(['status' => $next, 'updated_at' => DbUtil::nowStr()]);
        if ($next === 'SUSPENDED') {
            DB::table('api_tokens')->whereIn('user_id', DB::table('users')->where('center_id', $id)->select('id'))->delete();
        }
        DbUtil::audit($id, $actorId, 'CENTER_'.$next, 'Center', $id);
        return $next;
    }

    /** Markazga direktor/admin qo'shish. */
    public static function addStaff(int $actorId, int $centerId, array $d): int
    {
        self::center($centerId);
        $phone = DbUtil::normalizePhone($d['phone']);
        if (!preg_match('/^\+\d{9,15}$/', $phone)) {
            Err::fail('BAD_PHONE', "Telefon raqami noto'g'ri");
        }
        if (AccountService::phoneTaken($phone, $centerId)) {
            Err::fail('PHONE_TAKEN', 'Bu telefon shu markazda allaqachon bor');
        }
        $uid =DbUtil::insert('users', [
            'center_id' => $centerId, 'role' => $d['role'], 'full_name' => $d['full_name'], 'phone' => $phone,
            'password' => Hash::make($d['password']), 'updated_at' => DbUtil::nowStr(),
        ]);
        DbUtil::audit($centerId, $actorId, 'STAFF_CREATED', 'User', $uid, ['role' => $d['role']]);
        return $uid;
    }

    /** Markaz xodimi (direktor/admin) parolini tiklash. */
    public static function resetStaffPassword(int $actorId, int $centerId, int $userId, string $password): void
    {
        $u = DB::table('users')->where('id', $userId)->where('center_id', $centerId)->whereIn('role', ['DIRECTOR', 'ADMIN'])->whereNull('deleted_at')->first();
        if (!$u) {
            Err::fail('NOT_FOUND', 'Foydalanuvchi topilmadi', 404);
        }
        DB::table('users')->where('id', $userId)->update(['password' => Hash::make($password), 'updated_at' => DbUtil::nowStr()]);
        DB::table('api_tokens')->where('user_id', $userId)->delete();
        DbUtil::audit($centerId, $actorId, 'PASSWORD_RESET', 'User', $userId);
    }
}
