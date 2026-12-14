<?php

use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // 同一個 Email 加 IP 每分鐘最多試 5 次，擋暴力猜密碼。
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// 後台：除了首頁，每條路由都必須掛 can:權限代號，由後端擋，不只是藏選單。
// tests/Feature/Permission/AdminRouteGuardTest.php 會檢查有沒有漏掛。
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => view('layouts.admin'))->name('dashboard');

    Route::get('/orders', [OrderController::class, 'index'])->middleware('can:orders.view')->name('orders');

    // 各功能區的占位頁。之後的里程碑做出功能時，把 closure 換成 Admin 底下的 Controller，can 保留。
    $sections = [
        'imports' => ['訂單匯入', 'orders.import'],
        'inventory' => ['庫存', 'inventory.view'],
        'shipments' => ['物流', 'shipments.manage'],
        'payments' => ['金流紀錄', 'payments.view'],
        'notifications' => ['通知紀錄', 'notifications.view'],
        'reports' => ['報表', 'reports.view'],
        'exports' => ['ERP 匯出', 'exports.run'],
    ];

    foreach ($sections as $uri => [$label, $permission]) {
        Route::get("/{$uri}", fn () => view('layouts.admin', ['placeholder' => $label]))
            ->middleware("can:{$permission}")
            ->name($uri);
    }
});
