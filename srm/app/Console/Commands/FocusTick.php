<?php

namespace App\Console\Commands;

use App\Services\LessonService;
use Illuminate\Console\Command;

/** Cron har daqiqada chaqiradi; ichida 10 soniyalik qadam bilan ~1 daqiqa ishlaydi. */
class FocusTick extends Command
{
    protected $signature = 'focus:tick {--once : faqat bir marta}';
    protected $description = 'Dars sessiyalarini avtomatik yakunlash va lock fail-safe tekshiruvlari';

    public function handle(): int
    {
        $rounds = $this->option('once') ? 1 : 6;
        for ($i = 0; $i < $rounds; $i++) {
            try {
                LessonService::housekeeping();
            } catch (\Throwable $e) {
                report($e);
            }
            if ($i < $rounds - 1) {
                sleep(10);
            }
        }
        return self::SUCCESS;
    }
}
