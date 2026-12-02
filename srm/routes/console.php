<?php

use Illuminate\Support\Facades\Schedule;

// Tavsiya: aaPanel Cron'ga to'g'ridan-to'g'ri `php artisan focus:tick` (har daqiqa) qo'ying — qarang docs/DEPLOY_AAPANEL.md.
// Agar `schedule:run` ishlatsangiz (proc_open ruxsat etilgan bo'lsa), quyidagi jadval ham ishlaydi:
Schedule::command('focus:tick')->everyMinute()->withoutOverlapping(2);
Schedule::command('focus:cleanup')->dailyAt('03:30');
