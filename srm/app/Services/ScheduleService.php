<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\DB;

/**
 * Guruh jadvali: hafta kunlari (slotlar), o'qituvchi/xona to'qnashuvlari, darslarni bekor qilish.
 * Slot vaqtlari markaz vaqt zonasida (HH:MM); darslar UTC da yaratiladi (AdminService::generateLessons).
 */
final class ScheduleService
{
    public const DAYS = [1 => 'Dushanba', 2 => 'Seshanba', 3 => 'Chorshanba', 4 => 'Payshanba', 5 => 'Juma', 6 => 'Shanba', 7 => 'Yakshanba'];

    public static function validTime(string $t): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
    }

    /**
     * Berilgan kun/vaqt oralig'ida to'qnashuvlar (boshqa guruhlar: o'qituvchi yoki xona band; o'z guruhi: kesishuv).
     * @return string[] odam o'qiydigan xabarlar
     */
    public static function conflicts(int $centerId, int $groupId, int $teacherId, ?int $roomId, int $weekday, string $start, string $end, string $validFrom, ?string $validTo = null, ?int $ignoreSlotId = null): array
    {
        $rows = DB::table('schedule_slots as s')->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('g.center_id', $centerId)->whereNull('g.deleted_at')->where('g.status', 'ACTIVE')
            ->where('s.weekday', $weekday)->where('s.start_time', '<', $end)->where('s.end_time', '>', $start)
            ->where(fn ($q) => $q->whereNull('s.valid_to')->orWhere('s.valid_to', '>=', $validFrom))
            ->when($validTo, fn ($q) => $q->where('s.valid_from', '<=', $validTo))
            ->when($ignoreSlotId, fn ($q) => $q->where('s.id', '!=', $ignoreSlotId))
            ->where(function ($q) use ($groupId, $teacherId, $roomId) {
                $q->where('g.id', $groupId)->orWhere('g.teacher_id', $teacherId);
                if ($roomId) {
                    $q->orWhereRaw('COALESCE(s.room_id, g.room_id) = ?', [$roomId]);
                }
            })
            ->get(['g.id as gid', 'g.name', 'g.teacher_id', 's.start_time', 's.end_time']);

        $out = [];
        foreach ($rows as $r) {
            $why = (int) $r->gid === $groupId ? 'shu guruhning o\'zida kesishadi'
                : ((int) $r->teacher_id === $teacherId ? "o'qituvchi band" : 'xona band');
            $out[] = self::DAYS[$weekday]." {$r->start_time}–{$r->end_time}: «{$r->name}» ({$why})";
        }
        return $out;
    }

    /** Bir nechta hafta kuniga bir xil vaqtli slot qo'shadi (hammasi yoki hech biri). @param int[] $weekdays */
    public static function addSlots(int $centerId, object $group, array $weekdays, string $start, string $end, string $validFrom, ?int $roomId = null): int
    {
        $weekdays = array_values(array_unique(array_map('intval', $weekdays)));
        if (!$weekdays || array_diff($weekdays, array_keys(self::DAYS))) {
            Err::fail('BAD_INPUT', 'Kamida bitta hafta kunini tanlang');
        }
        if (!self::validTime($start) || !self::validTime($end) || $start >= $end) {
            Err::fail('BAD_TIME', "Tugash vaqti boshlanishdan keyin bo'lishi kerak");
        }
        if ($roomId && !DB::table('rooms')->where('id', $roomId)->where('center_id', $centerId)->exists()) {
            Err::fail('BAD_INPUT', "Xona noto'g'ri");
        }
        $room = $roomId ?: ($group->room_id ? (int) $group->room_id : null);
        $problems = [];
        foreach ($weekdays as $wd) {
            array_push($problems, ...self::conflicts($centerId, (int) $group->id, (int) $group->teacher_id, $room, $wd, $start, $end, $validFrom));
        }
        if ($problems) {
            Err::fail('SLOT_CONFLICT', "Jadval to'qnashuvi: ".implode('; ', $problems));
        }
        DB::table('schedule_slots')->insert(array_map(fn ($wd) => [
            'group_id' => $group->id, 'weekday' => $wd, 'start_time' => $start, 'end_time' => $end,
            'room_id' => $roomId ?: null, 'valid_from' => $validFrom,
        ], $weekdays));
        return count($weekdays);
    }

    /**
     * Slotni olib tashlaydi: kelajakdagi rejalashtirilgan darslar o'chadi.
     * O'tgan/boshlangan darslar bor bo'lsa slot saqlanadi, faqat amal qilish muddati kecha bilan yopiladi.
     */
    public static function deleteSlot(int $centerId, int $groupId, int $slotId): void
    {
        $slot = DB::table('schedule_slots as s')->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('s.id', $slotId)->where('g.id', $groupId)->where('g.center_id', $centerId)->first(['s.*']);
        if (!$slot) {
            Err::fail('NOT_FOUND', 'Slot topilmadi', 404);
        }
        DB::transaction(function () use ($slotId) {
            DB::table('lessons')->where('slot_id', $slotId)->where('status', 'SCHEDULED')->where('planned_start_at', '>=', DbUtil::nowStr())->delete();
            if (DB::table('lessons')->where('slot_id', $slotId)->exists()) {
                DB::table('schedule_slots')->where('id', $slotId)->update(['valid_to' => DbUtil::now()->subDay()->format('Y-m-d')]);
            } else {
                DB::table('schedule_slots')->where('id', $slotId)->delete();
            }
        });
    }

    /** Guruh nomi/o'qituvchi/xonasini o'zgartiradi; kelajakdagi rejalashtirilgan darslar ham yangilanadi. */
    public static function updateGroup(int $centerId, int $groupId, string $name, int $teacherId, ?int $roomId): void
    {
        $g = DB::table('groups')->where('id', $groupId)->where('center_id', $centerId)->whereNull('deleted_at')->first();
        if (!$g) {
            Err::fail('NOT_FOUND', 'Guruh topilmadi', 404);
        }
        if (!DB::table('users')->where('id', $teacherId)->where('center_id', $centerId)->where('role', 'TEACHER')->where('status', 'ACTIVE')->whereNull('deleted_at')->exists()) {
            Err::fail('BAD_INPUT', "O'qituvchi noto'g'ri yoki faol emas");
        }
        if ($roomId && !DB::table('rooms')->where('id', $roomId)->where('center_id', $centerId)->exists()) {
            Err::fail('BAD_INPUT', "Xona noto'g'ri");
        }
        // Yangi o'qituvchi/xona bilan mavjud slotlar boshqa guruhlar bilan to'qnashmasligi kerak
        $today = DbUtil::now()->format('Y-m-d');
        $problems = [];
        foreach (DB::table('schedule_slots')->where('group_id', $groupId)->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $today))->get() as $s) {
            array_push($problems, ...array_filter(
                self::conflicts($centerId, $groupId, $teacherId, $s->room_id ? (int) $s->room_id : $roomId, (int) $s->weekday, $s->start_time, $s->end_time, max($today, $s->valid_from), $s->valid_to, (int) $s->id),
                fn ($m) => !str_contains($m, 'shu guruhning')
            ));
        }
        if ($problems) {
            Err::fail('SLOT_CONFLICT', "O'zgartirib bo'lmaydi, jadval to'qnashadi: ".implode('; ', array_unique($problems)));
        }
        DB::transaction(function () use ($groupId, $name, $teacherId, $roomId) {
            DB::table('groups')->where('id', $groupId)->update(['name' => $name, 'teacher_id' => $teacherId, 'room_id' => $roomId]);
            DB::update(
                "UPDATE lessons l LEFT JOIN schedule_slots s ON s.id = l.slot_id
                 SET l.teacher_id = ?, l.room_id = COALESCE(s.room_id, ?)
                 WHERE l.group_id = ? AND l.status = 'SCHEDULED' AND l.planned_start_at >= ?",
                [$teacherId, $roomId, $groupId, DbUtil::nowStr()]
            );
        });
    }

    /** Markaz vaqt zonasidagi kunning UTC chegaralari: [from, to) 'Y-m-d H:i:s'. */
    public static function dayRangeUtc(string $date, string $tz): array
    {
        $s = \Carbon\Carbon::parse($date, $tz)->startOfDay();
        return [$s->copy()->utc()->format('Y-m-d H:i:s'), $s->copy()->addDay()->utc()->format('Y-m-d H:i:s')];
    }

    /** Barcha xonalar: bugungi darslar soni, hozir band/bo'shligi, haftalik slotlar soni. */
    public static function roomsOverview(int $centerId, string $tz): array
    {
        $rooms = DB::table('rooms')->where('center_id', $centerId)->orderBy('name')->get();
        [$from, $to] = self::dayRangeUtc(DbUtil::now()->setTimezone($tz)->format('Y-m-d'), $tz);
        $today = DB::table('lessons as l')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->where('l.center_id', $centerId)->whereNotNull('l.room_id')->where('l.status', '!=', 'CANCELLED')
            ->where('l.planned_start_at', '>=', $from)->where('l.planned_start_at', '<', $to)
            ->orderBy('l.planned_start_at')->get(['l.room_id', 'l.planned_start_at', 'l.planned_end_at', 'g.name as group_name'])->groupBy('room_id');
        $weekly = DB::table('schedule_slots as s')->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('g.center_id', $centerId)->whereNull('g.deleted_at')->where('g.status', 'ACTIVE')
            ->where(fn ($q) => $q->whereNull('s.valid_to')->orWhere('s.valid_to', '>=', DbUtil::now()->format('Y-m-d')))
            ->selectRaw('COALESCE(s.room_id, g.room_id) rid, COUNT(*) n')->groupBy('rid')->pluck('n', 'rid');

        $now = DbUtil::nowStr();
        return $rooms->map(function ($r) use ($today, $weekly, $now) {
            $ls = $today->get($r->id) ?? collect();
            $cur = $ls->first(fn ($l) => $l->planned_start_at <= $now && $l->planned_end_at > $now);
            $next = $ls->first(fn ($l) => $l->planned_start_at > $now);
            return (object) [
                'id' => (int) $r->id, 'name' => $r->name, 'capacity' => $r->capacity,
                'todayCount' => $ls->count(), 'weekSlots' => (int) ($weekly[$r->id] ?? 0),
                'current' => $cur, 'next' => $next,
            ];
        })->all();
    }

    /** Xonaning haftalik jadvali: [weekday => slotlar (vaqt bo'yicha)]. */
    public static function roomWeek(int $centerId, int $roomId): array
    {
        $rows = DB::table('schedule_slots as s')->join('groups as g', 'g.id', '=', 's.group_id')
            ->join('subjects as sub', 'sub.id', '=', 'g.subject_id')->join('users as t', 't.id', '=', 'g.teacher_id')
            ->where('g.center_id', $centerId)->whereNull('g.deleted_at')->where('g.status', 'ACTIVE')
            ->whereRaw('COALESCE(s.room_id, g.room_id) = ?', [$roomId])
            ->where(fn ($q) => $q->whereNull('s.valid_to')->orWhere('s.valid_to', '>=', DbUtil::now()->format('Y-m-d')))
            ->orderBy('s.weekday')->orderBy('s.start_time')
            ->get(['s.weekday', 's.start_time', 's.end_time', 'g.id as group_id', 'g.name as group_name', 'sub.name as subject', 't.full_name as teacher']);
        $out = array_fill_keys(array_keys(self::DAYS), []);
        foreach ($rows as $r) {
            $out[(int) $r->weekday][] = $r;
        }
        return $out;
    }

    /** Xonadagi aniq sanadagi darslar (bekor qilinganlari ham belgilanadi). */
    public static function roomDay(int $centerId, int $roomId, string $date, string $tz): array
    {
        [$from, $to] = self::dayRangeUtc($date, $tz);
        return DB::table('lessons as l')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->join('subjects as sub', 'sub.id', '=', 'g.subject_id')->join('users as t', 't.id', '=', 'l.teacher_id')
            ->where('l.center_id', $centerId)->where('l.room_id', $roomId)
            ->where('l.planned_start_at', '>=', $from)->where('l.planned_start_at', '<', $to)
            ->orderBy('l.planned_start_at')
            ->get(['l.id', 'l.status', 'l.planned_start_at', 'l.planned_end_at', 'g.id as group_id', 'g.name as group_name', 'sub.name as subject', 't.full_name as teacher'])->all();
    }

    /** Rejalashtirilgan darsni bekor qiladi (boshlangan/yakunlangan darsga tegilmaydi). */
    public static function cancelLesson(int $centerId, int $lessonId): void
    {
        $n = DB::table('lessons')->where('id', $lessonId)->where('center_id', $centerId)->where('status', 'SCHEDULED')->update(['status' => 'CANCELLED']);
        if (!$n) {
            Err::fail('NOT_FOUND', "Dars topilmadi yoki uni bekor qilib bo'lmaydi", 404);
        }
    }
}
