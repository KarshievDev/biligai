<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Yagona vaqt manbai va yozuv yordamchilari. Vaqtlar UTC 'Y-m-d H:i:s'. */
final class DbUtil
{
    /** Server vaqti (UTC). Testlarda Carbon::setTestNow() bilan almashtiriladi. */
    public static function now(): Carbon
    {
        return Carbon::now('UTC');
    }

    public static function nowStr(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    public static function nowMs(): int
    {
        return (int) floor(self::now()->getPreciseTimestamp(3));
    }

    public static function ts(?string $s): ?Carbon
    {
        return $s ? Carbon::parse($s, 'UTC') : null;
    }

    public static function iso(?string $s): ?string
    {
        return $s ? Carbon::parse($s, 'UTC')->toIso8601ZuluString() : null;
    }

    private const TABLES_WITH_CREATED_AT = [
        'centers', 'users', 'api_tokens', 'devices', 'groups', 'lessons',
        'files', 'qr_scan_attempts', 'lock_sessions', 'whitelist_contacts',
        'notifications', 'audit_logs', 'payments',
        'courses', 'course_lessons', 'course_orders', 'course_enrollments', 'account_links', 'teacher_applications',
    ];
    /** created_at mavjud jadvallarga created_at ni avtomatik qo'shib yozadi. */
    public static function insert(string $table, array $data): int
    {
        if (in_array($table, self::TABLES_WITH_CREATED_AT, true)) {
            $data += ['created_at' => self::nowStr()];
        }
        return (int) DB::table($table)->insertGetId($data);
    }

    public static function json(mixed $v): ?string
    {
        return $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function audit(int $centerId, ?int $actorId, string $action, string $entityType, int|string $entityId, array $meta = []): void
    {
        self::insert('audit_logs', [
            'center_id' => $centerId, 'actor_id' => $actorId, 'action' => $action,
            'entity_type' => $entityType, 'entity_id' => (string) $entityId, 'meta' => self::json($meta),
        ]);
    }

    public static function normalizePhone(string $raw): string
    {
        $d = preg_replace('/[^\d+]/', '', $raw) ?? '';
        if (str_starts_with($d, '+')) {
            return $d;
        }
        if (strlen($d) === 9) {
            return '+998'.$d;
        }
        return '+'.$d;
    }
}
