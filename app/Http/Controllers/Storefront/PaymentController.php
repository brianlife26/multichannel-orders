<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payment\EcpayCheckoutService;
use App\Services\Payment\PaymentNotAllowedException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * 官網訂單付款：產生綠界表單，瀏覽器自動送到綠界測試環境的付款頁。
 */
class PaymentController extends Controller
{
    /** 綠界伺服器端付款通知的路徑，MS4-T3 的端點掛在這裡 */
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
}
