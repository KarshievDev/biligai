<?php

namespace Tests\Unit;

use App\Support\LockPolicy;
use PHPUnit\Framework\TestCase;

class LockPolicyTest extends TestCase
{
    private string $sk;
    private string $pk;

    protected function setUp(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $this->sk = base64_encode(sodium_crypto_sign_secretkey($kp));
        $this->pk = base64_encode(sodium_crypto_sign_publickey($kp));
    }

    private function policy(): array
    {
        return ['v' => 1, 'lock_session_id' => 1, 'remaining_ms' => 60000, 'hard_cap_ms' => 120000,
            'allow' => ['whitelist' => [['label' => 'Ota', 'e164' => '+998901112233']], 'sms' => true, 'emergency_numbers' => ['112']]];
    }

    public function test_signature_verifies(): void
    {
        $s = LockPolicy::sign($this->policy(), $this->sk);
        $this->assertTrue(LockPolicy::verify($s['payload'], $s['signature'], $this->pk));
    }

    public function test_tampered_payload_is_rejected(): void
    {
        $s = LockPolicy::sign($this->policy(), $this->sk);
        $tampered = str_replace('"remaining_ms":60000', '"remaining_ms":99999999', $s['payload']);
        $this->assertNotSame($s['payload'], $tampered);
        $this->assertFalse(LockPolicy::verify($tampered, $s['signature'], $this->pk));
    }

    public function test_canonical_json_ignores_key_order(): void
    {
        $this->assertSame(
            LockPolicy::canonical(['b' => 1, 'a' => ['d' => 1, 'c' => 2]]),
            LockPolicy::canonical(['a' => ['c' => 2, 'd' => 1], 'b' => 1]),
        );
    }

    public function test_offline_code_windows(): void
    {
        $now = 10 * 600_000 + 5_000;
        $code = LockPolicy::offlineCode('sec', $now);
        $this->assertMatchesRegularExpression('/^\d{8}$/', $code);
        $this->assertTrue(LockPolicy::verifyOfflineCode('sec', $code, $now));
        $this->assertTrue(LockPolicy::verifyOfflineCode('sec', $code, $now + 600_000));
        $this->assertFalse(LockPolicy::verifyOfflineCode('sec', $code, $now + 2 * 600_000));
        $this->assertFalse(LockPolicy::verifyOfflineCode('other', $code, $now));
    }
}
