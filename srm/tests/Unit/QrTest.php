<?php

namespace Tests\Unit;

use App\Support\Qr;
use PHPUnit\Framework\TestCase;

class QrTest extends TestCase
{
    private const SECRET = 'test-secret';
    private const BASE = 1_800_000_000_000;

    private function token(int $ms, int $sid = 7): string
    {
        return Qr::sign(self::SECRET, $sid, Qr::slotOf($ms));
    }

    public function test_current_slot_is_valid(): void
    {
        $r = Qr::verify(self::SECRET, $this->token(self::BASE), self::BASE);
        $this->assertTrue($r['ok']);
        $this->assertSame(7, $r['sessionId']);
    }

    public function test_previous_slot_grace_is_valid(): void
    {
        $r = Qr::verify(self::SECRET, $this->token(self::BASE), self::BASE + Qr::SLOT * 1000);
        $this->assertTrue($r['ok']);
    }

    public function test_two_slots_old_is_expired(): void
    {
        $r = Qr::verify(self::SECRET, $this->token(self::BASE), self::BASE + 2 * Qr::SLOT * 1000 + 1000);
        $this->assertSame(['ok' => false, 'reason' => 'EXPIRED'], $r);
    }

    public function test_future_slot_is_expired(): void
    {
        $r = Qr::verify(self::SECRET, $this->token(self::BASE + 5 * Qr::SLOT * 1000), self::BASE);
        $this->assertSame(['ok' => false, 'reason' => 'EXPIRED'], $r);
    }

    public function test_wrong_secret_is_bad_signature(): void
    {
        $t = Qr::sign('other', 7, Qr::slotOf(self::BASE));
        $this->assertSame(['ok' => false, 'reason' => 'BAD_SIGNATURE'], Qr::verify(self::SECRET, $t, self::BASE));
    }

    public function test_tampered_session_id_is_bad_signature(): void
    {
        $p = explode('.', $this->token(self::BASE));
        $p[1] = '8';
        $this->assertSame(['ok' => false, 'reason' => 'BAD_SIGNATURE'], Qr::verify(self::SECRET, implode('.', $p), self::BASE));
    }

    public function test_malformed(): void
    {
        $this->assertSame(['ok' => false, 'reason' => 'MALFORMED'], Qr::verify(self::SECRET, 'garbage', self::BASE));
        $this->assertSame(['ok' => false, 'reason' => 'MALFORMED'], Qr::verify(self::SECRET, 'v2.1.2.abc', self::BASE));
    }
}
