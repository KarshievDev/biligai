<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Settings
{
    /** Markaz sozlamalari (centers.settings) + standart qiymatlar. */
    public static function forCenter(int $centerId): array
    {
        $row = DB::table('centers')->where('id', $centerId)->first();
        $custom = $row && $row->settings ? (json_decode($row->settings, true) ?: []) : [];
        return array_merge(config('focus.defaults'), $custom);
    }

    public static function timezone(int $centerId): string
    {
        return DB::table('centers')->where('id', $centerId)->value('timezone') ?: 'Asia/Tashkent';
    }
}
