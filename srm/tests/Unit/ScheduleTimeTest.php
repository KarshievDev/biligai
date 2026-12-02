<?php

namespace Tests\Unit;

use App\Services\ScheduleService;
use PHPUnit\Framework\TestCase;

class ScheduleTimeTest extends TestCase
{
    public function test_valid_time(): void
    {
        $this->assertTrue(ScheduleService::validTime('09:00'));
        $this->assertTrue(ScheduleService::validTime('23:59'));
        $this->assertFalse(ScheduleService::validTime('24:00'));
        $this->assertFalse(ScheduleService::validTime('9:00'));
        $this->assertFalse(ScheduleService::validTime('09:60'));
    }

    public function test_weekday_names_cover_week(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_keys(ScheduleService::DAYS));
    }
}
