<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/** Blade uchun: UTC vaqtni markaz vaqt zonasida ko'rsatish. */
final class Fmt
{
    private static ?string $tz = null;

    private static function tz(): string
    {
        return self::$tz ??= (Auth::check() ? Settings::timezone((int) Auth::user()->center_id) : 'Asia/Tashkent');
    }

    public static function dt(?string $utc): string
    {
        return $utc ? DbUtil::ts($utc)->setTimezone(self::tz())->format('d.m.Y H:i') : '—';
    }

    public static function date(?string $utc): string
    {
        return $utc ? DbUtil::ts($utc)->setTimezone(self::tz())->format('d.m.Y') : '—';
    }

    public static function time(?string $utc): string
    {
        return $utc ? DbUtil::ts($utc)->setTimezone(self::tz())->format('H:i') : '—';
    }

    /** datetime-local input (markaz vaqti) -> UTC 'Y-m-d H:i:s' */
    public static function localToUtc(string $local): string
    {
        return \Carbon\Carbon::parse($local, self::tz())->utc()->format('Y-m-d H:i:s');
    }

    public static function attendance(?string $s): string
    {
        return match ($s) {
            'PRESENT' => '<span class="badge green">Keldi</span>',
            'LATE' => '<span class="badge amber">Kechikdi</span>',
            'ABSENT' => '<span class="badge red">Kelmadi</span>',
            default => '<span class="badge">Belgilanmagan</span>',
        };
    }

    public static function mode(?string $m): string
    {
        $label = ['ANDROID_DEVICE_OWNER' => 'To\'liq (Device Owner)', 'IOS_MDM_SINGLE_APP' => 'To\'liq (MDM)',
            'ANDROID_ACCESSIBILITY' => 'Qisman (Accessibility)', 'IOS_SCREENTIME' => 'Qisman (Screen Time)', 'NONE' => 'Bloklash yo\'q'];
        if (!$m) return '—';
        $tone = in_array($m, ['ANDROID_DEVICE_OWNER', 'IOS_MDM_SINGLE_APP'], true) ? 'green' : ($m === 'NONE' ? 'red' : 'amber');
        return '<span class="badge '.$tone.'">'.e($label[$m] ?? $m).'</span>';
    }

    public static function lock(?string $s): string
    {
        return match ($s) {
            'LOCKED' => '<span class="badge green">Bloklangan</span>',
            'PENDING' => '<span class="badge amber">Kutilmoqda</span>',
            'UNLOCKED' => '<span class="badge blue">Ochilgan</span>',
            'FAILED' => '<span class="badge red">Bloklanmadi</span>',
            default => '<span class="badge">Skaner qilmagan</span>',
        };
    }
}
