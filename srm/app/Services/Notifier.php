<?php

namespace App\Services;

use App\Support\DbUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * In-app bildirishnoma (DB) + Expo Push. Push tashqi xizmat (Expo) orqali ketadi:
 * yuklamada faqat tur va ID'lar; matnda farzand ismi bo'lishi mumkin (ota-ona bildirishnomalari).
 * Muhim signallar (unlock) qurilmada push'ga bog'liq emas — qurilma o'zi so'rab turadi.
 */
final class Notifier
{
    public static function notify(int $userId, string $type, string $title, string $body, array $data = []): void
    {
        DbUtil::insert('notifications', [
            'user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body, 'data' => DbUtil::json($data),
        ]);
        self::push([$userId], ['type' => $type] + $data, $title, $body);
    }

    /** @param int[] $userIds */
    public static function notifyMany(array $userIds, string $type, string $title, string $body, array $data = []): void
    {
        foreach (array_unique($userIds) as $id) {
            self::notify((int) $id, $type, $title, $body, $data);
        }
    }

    /** @param int[] $userIds */
    public static function push(array $userIds, array $data, ?string $title = null, ?string $body = null): void
    {
        if (!$userIds) {
            return;
        }
        $tokens = DB::table('devices')->whereIn('user_id', $userIds)->whereNull('revoked_at')
            ->whereNotNull('push_token')->pluck('push_token')->all();
        if (!$tokens) {
            return;
        }
        $messages = array_map(fn ($t) => array_filter([
            'to' => $t, 'data' => array_map('strval', $data), 'priority' => 'high',
            'title' => $title, 'body' => $body, 'sound' => $title ? 'default' : null,
            '_contentAvailable' => true,
        ], fn ($v) => $v !== null), $tokens);

        try {
            $req = Http::timeout(5)->acceptJson();
            if ($tok = config('focus.expo_access_token')) {
                $req = $req->withToken($tok);
            }
            $req->post(config('focus.expo_push_url'), $messages);
        } catch (\Throwable $e) {
            Log::warning('push failed: '.$e->getMessage());
        }
    }
}
