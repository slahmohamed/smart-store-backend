<?php

use App\Jobs\GenerateDailyLiquiditySummaryJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// جدولة المهمة اليومية لمحرك السيولة وإعادة الاستثمار وفحص هوامش الربح الحرجة لكافة المتاجر النشطة (الساعة 23:30 يومياً)
Schedule::job(new GenerateDailyLiquiditySummaryJob())->dailyAt('23:30');
