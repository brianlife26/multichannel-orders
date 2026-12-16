<?php

use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ShipmentController as AdminShipmentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\PaymentController;
use App\Http\Controllers\Storefront\ShipmentController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('welcome');
});

// 官網下單：不需要登入。訂單頁只接受簽章網址，改網址看不到別人的訂單。
Route::get('/shop', [CheckoutController::class, 'create'])->name('storefront.checkout');
Route::post('/shop/orders', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('storefront.orders.store');
Route::get('/shop/orders/{order:order_no}', [CheckoutController::class, 'show'])->middleware('signed')->name('storefront.orders.show');
// 付款按鈕也走簽章網址：每按一次會開一筆金流紀錄，不讓人對別人的訂單亂按。
Route::post('/shop/orders/{order:order_no}/payments', [PaymentController::class, 'store'])->middleware(['signed', 'throttle:10,1'])->name('storefront.orders.pay');
// 綠界伺服器端付款通知：由綠界主機送來，沒有 CSRF token，在 bootstrap/app.php 排除；靠檢查碼驗證來源。
Route::post(PaymentController::NOTIFY_PATH, [PaymentController::class, 'notify'])->name('payments.ecpay.notify');
// 超商取貨選店：按鈕走簽章網址，每按一次開一個選店編號。
Route::post('/shop/orders/{order:order_no}/cvs-store', [ShipmentController::class, 'selectStore'])->middleware(['signed', 'throttle:10,1'])->name('storefront.orders.cvs-store');
// 綠界選店結果：消費者瀏覽器從綠界頁面跨站 POST 回來。SameSite=Lax 的 session Cookie 不會跟著送，
// 若照常啟動 session，回應會發一個新的 session Cookie，把消費者原本的登入與 session 蓋掉；
// 所以這條不啟動 session，也就沒有 CSRF token 可驗。來源改由選店編號（用過即丟）確認，見 EcpayCvsMapService。
Route::post(ShipmentController::MAP_RESULT_PATH, [ShipmentController::class, 'mapResult'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->middleware('throttle:30,1')
    ->name('logistics.ecpay.map-result');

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
    Route::get('/payments', [AdminPaymentController::class, 'index'])->middleware('can:payments.view')->name('payments');
    // 蝦皮、momo（模擬）訂單匯入。上傳限每分鐘 10 次，避免連點重複送出大量檔案。
    Route::get('/imports', [ImportController::class, 'index'])->middleware('can:orders.import')->name('imports');
    Route::post('/imports', [ImportController::class, 'store'])->middleware(['can:orders.import', 'throttle:10,1'])->name('imports.store');
    // 物流：建立綠界物流單會呼叫綠界測試環境，限每分鐘 10 次。
    Route::get('/shipments', [AdminShipmentController::class, 'index'])->middleware('can:shipments.manage')->name('shipments');
    Route::post('/shipments/{shipment}/ecpay-order', [AdminShipmentController::class, 'store'])->middleware(['can:shipments.manage', 'throttle:10,1'])->name('shipments.ecpay-order');
    Route::post('/shipments/{shipment}/advance-status', [AdminShipmentController::class, 'advanceStatus'])->middleware(['can:shipments.manage', 'throttle:30,1'])->name('shipments.advance-status');

    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('can:notifications.view')->name('notifications');

    Route::get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports');

    // ERP 匯出：下載會把整段期間的訂單讀出來，限每分鐘 10 次。
    // 下載用 POST：後台每條 GET 路由都要是選單上的一頁（AdminMenuTest），下載不是一頁。
    Route::get('/exports', [ExportController::class, 'index'])->middleware('can:exports.run')->name('exports');
    Route::post('/exports/download',[ExportController::class, 'download'])->middleware(['can:exports.run', 'throttle:10,1'])->name('exports.download');

    // 各功能區的占位頁。之後的里程碑做出功能時，把 closure 換成 Admin 底下的 Controller，can 保留。
    $sections = [
        'inventory' => ['庫存', 'inventory.view'],
    ];

    foreach ($sections as $uri => [$label, $permission]) {
        Route::get("/{$uri}", fn () => view('layouts.admin', ['placeholder' => $label]))
            ->middleware("can:{$permission}")
            ->name($uri);
    }
});
