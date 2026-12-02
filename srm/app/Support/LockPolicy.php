<?php

namespace App\Support;

use RuntimeException;

/** Ed25519 (libsodium) bilan imzolangan lock policy va offline favqulodda kod. */
final class LockPolicy
{
    public const OFFLINE_WINDOW_MS = 600_000;

    /** Kalitlar tartiblangan deterministik JSON; mobil ilova xuddi shu baytlarni tekshiradi. */
    public static function canonical(mixed $v): string
    {
        return json_encode(self::sortKeys($v), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function sortKeys(mixed $v): mixed
    {
        if (!is_array($v)) {
            return $v;
        }
        if (array_is_list($v)) {
            return array_map([self::class, 'sortKeys'], $v);
        }
        ksort($v, SORT_STRING);
        return array_map([self::class, 'sortKeys'], $v);
    }

    /** @return array{payload:string,signature:string} */
    public static function sign(array $policy, ?string $secretKeyB64 = null): array
    {
        $b64 = $secretKeyB64 ?? config('focus.lock_secret_key');
        $sk = $b64 ? base64_decode($b64, true) : false;
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('LOCK_SIGNING_SECRET_KEY yaroqsiz (php artisan focus:gen-keys)');
        }
        $payload = self::canonical($policy);
        return ['payload' => $payload, 'signature' => base64_encode(sodium_crypto_sign_detached($payload, $sk))];
    }

    public static function verify(string $payload, string $signatureB64, string $publicKeyB64): bool
    {
        $sig = base64_decode($signatureB64, true);
        $pk = base64_decode($publicKeyB64, true);
        if ($sig === false || $pk === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }
        return sodium_crypto_sign_verify_detached($sig, $payload, $pk);
    }

    /** 8 xonali kod, 10 daqiqalik oynalar. */
    public static function offlineCode(string $secret, int $nowMs, int $windowOffset = 0): string
    {
        $w = intdiv($nowMs, self::OFFLINE_WINDOW_MS) + $windowOffset;
        $h = hash_hmac('sha256', (string) $w, $secret, true);
        $n = unpack('N', substr($h, -4))[1] & 0x7fffffff;
        return str_pad((string) ($n % 100_000_000), 8, '0', STR_PAD_LEFT);
    }

    public static function verifyOfflineCode(string $secret, string $code, int $nowMs): bool
    {
        foreach ([0, -1] as $o) {
            if (hash_equals(self::offlineCode($secret, $nowMs, $o), $code)) {
                return true;
            }
        }
        return false;
    }
}
