<?php

use App\Http\Controllers\Storefront\PaymentController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 沒登入的人一律導到登入頁；已登入的人打開登入頁就導回後台首頁。
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));

        // 綠界付款通知是綠界主機直接 POST，不會帶 CSRF token；來源改由檢查碼驗證。
        $middleware->validateCsrfTokens(except: [
            ltrim(PaymentController::NOTIFY_PATH, '/'),
        ]);

        // 檢查碼是用綠界送來的原值算的；去頭尾空白或把空字串轉 null 都會改到原值，
        // 讓檢查碼對不上、存下的原始通知也不是原文。這條路徑兩個都跳過。
        $isEcpayNotify = fn (Request $request) => $request->is(ltrim(PaymentController::NOTIFY_PATH, '/'));
        $middleware->trimStrings(except: [$isEcpayNotify]);
        $middleware->convertEmptyStringsToNull(except: [$isEcpayNotify]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
