<?php

namespace Tests\Unit;

use App\Services\BillingService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class BillingStateTest extends TestCase
{
    protected function setUp(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    private function center(string $status, ?string $until, bool $trial = false): object
    {
        return (object) ['status' => $status, 'valid_until' => $until, 'is_trial' => $trial];
    }

    public function test_states(): void
    {
        $this->assertSame('active', BillingService::state($this->center('ACTIVE', '2026-12-20')));
        $this->assertSame('active', BillingService::state($this->center('ACTIVE', '2026-12-10'))); // oxirgi kun hali faol
        $this->assertSame('expired', BillingService::state($this->center('ACTIVE', '2026-12-09')));
        $this->assertSame('trial', BillingService::state($this->center('ACTIVE', '2026-12-15', true)));
        $this->assertSame('suspended', BillingService::state($this->center('SUSPENDED', '2027-01-01')));
        $this->assertSame('active', BillingService::state($this->center('ACTIVE', null))); // cheksiz
    }

    public function test_days_left(): void
    {
        $this->assertSame(5, BillingService::daysLeft($this->center('ACTIVE', '2026-12-15')));
        $this->assertSame(0, BillingService::daysLeft($this->center('ACTIVE', '2026-12-10')));
        $this->assertSame(-1, BillingService::daysLeft($this->center('ACTIVE', '2026-12-09')));
        $this->assertNull(BillingService::daysLeft($this->center('ACTIVE', null)));
    }
}
