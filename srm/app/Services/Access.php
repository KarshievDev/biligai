<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Resource-guard: kim qaysi ob'ektga ega. Tenant (center_id) har doim tekshiriladi. */
final class Access
{
    public static function teacherGroup(object $user, int $groupId): object
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $user->center_id)->whereNull('deleted_at')->first();
        abort_if(!$g, 404, 'Guruh topilmadi');
        abort_if($user->role === 'TEACHER' && (int) $g->teacher_id !== (int) $user->id, 403, 'Bu sizning guruhingiz emas');
        return $g;
    }

    /**
     * Guruh chati: faqat shu guruh o'qituvchisi va guruhdagi (left_at NULL) o'quvchilar.
     * Admin va ota-onalar a'zo emas.
     */
    public static function chatGroup(object $user, int $groupId): object
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $user->center_id)->whereNull('deleted_at')->first();
        abort_if(!$g, 404, 'Guruh topilmadi');
        $ok = match ($user->role) {
            'TEACHER' => (int) $g->teacher_id === (int) $user->id,
            'STUDENT' => DB::table('group_student')->where('group_id', $groupId)->where('student_id', $user->id)->whereNull('left_at')->exists(),
            default => false,
        };
        abort_if(!$ok, 403, 'Siz bu guruh chatining a\'zosi emassiz');
        return $g;
    }

    /** Foydalanuvchi chat a'zosi bo'lgan guruhlar (id). @return int[] */
    public static function chatGroupIds(object $user): array
    {
        if ($user->role === 'TEACHER') {
            return DB::table('groups')->where('center_id', $user->center_id)->where('teacher_id', $user->id)->whereNull('deleted_at')->pluck('id')->map(fn ($v) => (int) $v)->all();
        }
        if ($user->role === 'STUDENT') {
            return DB::table('group_student as gs')->join('groups as g', 'g.id', '=', 'gs.group_id')
                ->where('gs.student_id', $user->id)->whereNull('gs.left_at')->where('g.center_id', $user->center_id)->whereNull('g.deleted_at')
                ->pluck('g.id')->map(fn ($v) => (int) $v)->all();
        }
        return [];
    }

    public static function parentChild(object $user, int $studentId): object
    {
        $link = DB::table('parent_student')->where('parent_id', $user->id)->where('student_id', $studentId)->first();
        abort_if(!$link, 403, 'Bu farzand sizga bog\'lanmagan');
        return $link;
    }

    /** Admin/direktor markazdagi istalgan o'quvchini, o'qituvchi esa o'z guruhidagi o'quvchini ko'ra oladi. */
    public static function staffStudent(object $user, int $studentId): object
    {
        $s = DB::table('users')->where('id', $studentId)->where('center_id', $user->center_id)
            ->where('role', 'STUDENT')->whereNull('deleted_at')->first();
        abort_if(!$s, 404, 'O\'quvchi topilmadi');
        if ($user->role === 'TEACHER') {
            $inMyGroup = DB::table('group_student as gs')->join('groups as g', 'g.id', '=', 'gs.group_id')
                ->where('gs.student_id', $studentId)->whereNull('gs.left_at')
                ->where('g.center_id', $user->center_id)->where('g.teacher_id', $user->id)->whereNull('g.deleted_at')->exists();
            abort_if(!$inMyGroup, 403, 'Bu o\'quvchi sizning guruhingizda emas');
        } elseif (!in_array($user->role, ['ADMIN', 'DIRECTOR'], true)) {
            abort(403, 'Ruxsat yo\'q');
        }
        return $s;
    }

    /** @return int[] */
    public static function childIds(int $parentId): array
    {
        return DB::table('parent_student')->where('parent_id', $parentId)->pluck('student_id')->map(fn ($v) => (int) $v)->all();
    }

    /** @return int[] */
    public static function parentIds(int $studentId): array
    {
        return DB::table('parent_student')->where('student_id', $studentId)->pluck('parent_id')->map(fn ($v) => (int) $v)->all();
    }

    /** @return int[] */
    public static function groupIds(int $studentId): array
    {
        return DB::table('group_student')->where('student_id', $studentId)->whereNull('left_at')->pluck('group_id')->map(fn ($v) => (int) $v)->all();
    }
}
