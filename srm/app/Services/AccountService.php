<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Bitta telefon raqam bir nechta markazda bo'lishi mumkin: har bir (markaz + rol) alohida `users` qatori.
 * Login telefon bo'yicha barcha faol hisoblarni topadi va paroli mos kelganlarini qaytaradi.
 */
class AccountService
{
    public const ROLE_LABELS = ['LEARNER' => "O'quvchi (mustaqil)", 'SUPERADMIN' => 'Superadmin', 'DIRECTOR' => 'Direktor', 'ADMIN' => 'Administrator', 'TEACHER' => "O'qituvchi", 'PARENT' => 'Ota-ona', 'STUDENT' => "O'quvchi"];

    /**
     * Telefon shu markazda allaqachon bormi (o'chirilganlar ham — unique indeks ularni ham sanaydi)?
     * Superadmin telefoni hech qaysi markazda ishlatilmaydi. Boshqa markazlardagi hisoblar to'sqinlik qilmaydi.
     */
    public static function phoneTaken(string $phone, ?int $centerId): bool
    {
        return DB::table('users')->where('phone', $phone)
            ->where(fn ($w) => $w->where('role', 'SUPERADMIN')->when($centerId, fn ($q) => $q->orWhere('center_id', $centerId)))
            ->exists();
    }

    /** Markazga bog'lanmagan hisob: mustaqil o'quvchi (LEARNER) yoki mustaqil o'qituvchi (TEACHER, center_id NULL). */
    public static function isIndependent(object $u): bool
    {
        return !$u->center_id && in_array($u->role, ['LEARNER', 'TEACHER'], true);
    }

    /** Markazsiz hisoblar orasida telefon bandmi (SUPERADMIN, LEARNER, mustaqil TEACHER — kutilayotgan/rad etilganlar ham). */
    public static function phoneTakenIndependent(string $phone): bool
    {
        return DB::table('users')->where('phone', $phone)->whereNull('center_id')->exists();
    }

    /** Parol to'g'ri, lekin hisob hali tasdiqlanmagan/rad etilgan bo'lsa holat: PENDING|REJECTED|null */
    public static function pendingState(string $phone, string $password): ?string
    {
        $rows = User::query()->whereNull('deleted_at')->whereIn('status', ['PENDING', 'REJECTED'])->where('phone', $phone)->get();
        foreach ($rows as $u) {
            if (Hash::check($password, $u->password)) {
                return $u->status;
            }
        }
        return null;
    }

    /** @return User[] paroli mos kelgan faol hisoblar */
    public static function matching(string $phone, string $password): array
    {
        $rows = User::query()->whereNull('deleted_at')->where('status', 'ACTIVE')->where('phone', $phone)->orderBy('id')->get();
        return $rows->filter(fn (User $u) => Hash::check($password, $u->password))->values()->all();
    }

    /** Markazi kirishga ruxsat beradigan hisoblar (obunasi tugagan markazning DIRECTOR/ADMIN i ham — to'lov uchun). */
    public static function usable(array $users): array
    {
        return array_values(array_filter($users, function ($u) {
            if ($u->role === 'SUPERADMIN' || self::isIndependent($u)) {
                return true;
            }
            $state = SuperService::centerState($u->center_id ? (int) $u->center_id : null);
            return $state === 'ok' || ($state === 'expired' && in_array($u->role, ['ADMIN', 'DIRECTOR'], true));
        }));
    }

    /** Markaz tanlash ro'yxati uchun: id, markaz nomi, rol. @param int[] $ids */
    public static function describe(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rows = DB::table('users as u')->leftJoin('centers as c', 'c.id', '=', 'u.center_id')
            ->whereIn('u.id', $ids)->whereNull('u.deleted_at')->where('u.status', 'ACTIVE')
            ->orderBy('c.name')->orderBy('u.id')
            ->get(['u.id', 'u.role', 'u.full_name', 'u.center_id', 'c.name as center_name']);
        return $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'centerId' => $r->center_id ? (int) $r->center_id : null,
            'centerName' => $r->center_name ?? 'Platforma',
            'role' => $r->role,
            'roleLabel' => self::ROLE_LABELS[$r->role] ?? $r->role,
            'fullName' => $r->full_name,
        ])->all();
    }
}
