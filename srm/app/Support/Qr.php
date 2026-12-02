<?php

namespace App\Support;

/**
 * Dinamik QR token: v1.{sessionId}.{slot}.{hmac}
 * slot = floor(serverUnix / 20). Secret har sessiya uchun alohida (DB'da shifrlangan).
 */
final class Qr
{
    public const SLOT = 20;
    public const VERSION = 'v1';

    public static function slotOf(int $serverMs): int
    {
        return intdiv($serverMs, 1000 * self::SLOT);
    }

    public static function slotEndsAtMs(int $slot): int
    {
        return ($slot + 1) * self::SLOT * 1000;
    }

    private static function mac(string $secret, int $sessionId, int $slot): string
    {
        return hash_hmac('sha256', self::VERSION."|{$sessionId}|{$slot}", $secret, true);
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string|false
    {
        return base64_decode(strtr($s, '-_', '+/'), true);
    }

    public static function sign(string $secret, int $sessionId, int $slot): string
    {
        return implode('.', [self::VERSION, $sessionId, $slot, self::b64(self::mac($secret, $sessionId, $slot))]);
    }

    /** @return array{ok:true,sessionId:int,slot:int}|array{ok:false,reason:string} */
    public static function verify(string $secret, string $token, int $serverMs): array
    {
        $p = explode('.', $token);
        if (count($p) !== 4 || $p[0] !== self::VERSION || !ctype_digit($p[1]) || !preg_match('/^-?\d+$/', $p[2])) {
            return ['ok' => false, 'reason' => 'MALFORMED'];
        }
        $sid = (int) $p[1];
        $slot = (int) $p[2];
        $sig = self::unb64($p[3]);
        if ($sig === false || !hash_equals(self::mac($secret, $sid, $slot), $sig)) {
            return ['ok' => false, 'reason' => 'BAD_SIGNATURE'];
        }
        $cur = self::slotOf($serverMs);
        if ($slot > $cur || $slot < $cur - 1) {
            return ['ok' => false, 'reason' => 'EXPIRED'];
        }
        return ['ok' => true, 'sessionId' => $sid, 'slot' => $slot];
    }
}
