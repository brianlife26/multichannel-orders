<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// demo 站每天台北時間凌晨 4 點重設資料。只在 APP_ENV=demo 登記，指令本身也會再檢查一次。
// 不用 Schedule::command：它會另開一個程序，demo 主機停用了 proc_open，會直接失敗。
// 回傳 false 時，排程會把這次執行記成失敗。
$demoReset = Schedule::call(fn () => Artisan::call('demo:reset') === 0)
    ->name('demo:reset')
    ->dailyAt('04:00')
    ->timezone('Asia/Taipei')
    ->environments(['demo']);

// 主機也停用了 pcntl_signal。排程預設會用它在中斷時釋放防重疊的鎖，這裡沒有用鎖，關掉。
$demoReset->releaseOnTerminationSignals = false;
