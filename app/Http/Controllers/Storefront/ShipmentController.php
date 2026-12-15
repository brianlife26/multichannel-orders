<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Logistics\EcpayCvsMapService;
use App\Services\Logistics\StoreSelectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * 官網訂單的超商取貨選店：送去綠界門市電子地圖，接回選好的門市。
 */
class ShipmentController extends Controller
{
    /** 綠界選店結果送回的路徑。routes/web.php 對這條拿掉 session 與 CSRF，原因見那裡的註解。 */
    public const MAP_RESULT_PATH = '/logistics/ecpay/cvs-map-result';

    public function selectStore(Order $order, EcpayCvsMapService $map): View|RedirectResponse
    {
        abort_unless($order->channel === 'website', 404);

        try {
            // 用目前請求的網址組，不依賴 APP_URL；這是瀏覽器送回來的，本機網址也收得到。
            $form = $map->start($order, url(self::MAP_RESULT_PATH));
        } catch (StoreSelectionException $e) {
            return redirect($this->orderUrl($order))->with('shipment_error', $e->getMessage());
        }

        return view('storefront.cvs-map', $form);
    }

    public function mapResult(Request $request, EcpayCvsMapService $map): RedirectResponse|Response
    {
        try {
            $shipment = $map->handleResult($request->post());
        } catch (StoreSelectionException $e) {
            Log::warning('綠界選店結果被拒', [
                'reason' => $e->getMessage(),
                'merchant_trade_no' => $request->post('MerchantTradeNo'),
            ]);

            return response()->view('storefront.cvs-map-error', ['message' => $e->getMessage()], 400);
        }

        return redirect($this->orderUrl($shipment->order));
    }

    private function orderUrl(Order $order): string
    {
        return URL::signedRoute('storefront.orders.show', ['order' => $order->order_no]);
    }
}
