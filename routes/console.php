<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// demo 站每天台北時間凌晨 4 點重設資料。只在 APP_ENV=demo 登記，指令本身也會再檢查一次。
Schedule::command('demo:reset')
    ->dailyAt('04:00')
    ->timezone('Asia/Taipei')
    ->environments(['demo']);
