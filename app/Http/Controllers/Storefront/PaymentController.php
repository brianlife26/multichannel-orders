<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payment\EcpayCheckoutService;
use App\Services\Payment\EcpayNotificationService;
use App\Services\Payment\InvalidNotificationException;
use App\Services\Payment\PaymentNotAllowedException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * 官網訂單付款：產生綠界表單，瀏覽器自動送到綠界測試環境的付款頁。
 */
class PaymentController extends Controller
{
    /** 綠界伺服器端付款通知的路徑；bootstrap/app.php 對這條排除 CSRF */
    public const NOTIFY_PATH = '/payments/ecpay/notify';

    public function store(Order $order, EcpayCheckoutService $ecpay): View|RedirectResponse
    {
        abort_unless($order->channel === 'website', 404);

        $orderUrl = URL::signedRoute('storefront.orders.show', ['order' => $order->order_no]);

        try {
            $checkout = $ecpay->start(
                $order,
                // 用目前請求的網址組，不依賴 APP_URL。綠界只送 80、443 port，本機收不到通知。
                url(self::NOTIFY_PATH),
                $orderUrl,
            );
        } catch (PaymentNotAllowedException $e) {
            return redirect($orderUrl)->with('payment_error', $e->getMessage());
        }

        return view('storefront.pay', $checkout);
    }

    /**
     * 綠界伺服器端付款通知。成功或重複通知回純文字 1|OK（HTTP 200），
     * 其餘回 0|原因，綠界會再重送。
     */
    public function notify(Request $request, EcpayNotificationService $ecpay): Response
    {
        try {
            $ecpay->handle($request->post());
        } catch (InvalidNotificationException $e) {
            Log::warning('綠界付款通知被拒', [
                'reason' => $e->getMessage(),
                'merchant_trade_no' => $request->post('MerchantTradeNo'),
            ]);

            return response('0|'.$e->getMessage(), 400)->header('Content-Type', 'text/plain');
        }

        return response('1|OK', 200)->header('Content-Type', 'text/plain');
    }
}
