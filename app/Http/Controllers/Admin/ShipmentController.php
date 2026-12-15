<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\Logistics\EcpayShipmentService;
use App\Services\Logistics\ShipmentCreationException;
use App\Services\Logistics\ShipmentStatusException;
use App\Services\Logistics\ShipmentStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShipmentController extends Controller
{
    /**
     * 建單時帶給綠界的物流狀態通知網址。綠界規定必填，但測試環境不發通知、本機也收不到，
     * 狀態改用「測試用」按鈕推進，所以這條路徑目前沒有接收的路由。
     */
    public const STATUS_NOTIFY_PATH = '/logistics/ecpay/status-notify';

    /**
     * 物流列表：已選門市的訂單，可以建立綠界物流單。
     */
    public function index(): View
    {
        // 路由已掛 can:shipments.manage；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('shipments.manage');

        return view('admin.shipments.index', [
            'shipments' => Shipment::with('order:id,order_no,recipient_name,total')
                ->latest()
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function store(Shipment $shipment, EcpayShipmentService $ecpay): RedirectResponse
    {
        Gate::authorize('shipments.manage');

        try {
            $shipment = $ecpay->create($shipment, url(self::STATUS_NOTIFY_PATH));
        } catch (ShipmentCreationException $e) {
            return redirect()->route('admin.shipments')->with('shipment_error', $shipment->order->order_no.'：'.$e->getMessage());
        }

        return redirect()->route('admin.shipments')
            ->with('shipment_status', $shipment->order->order_no.' 已建立綠界物流單，物流單號 '.$shipment->logistics_no.'。');
    }

    /**
     * 「測試用」按鈕：把物流狀態推進到下一步。只改本機資料庫，不呼叫綠界。
     */
    public function advanceStatus(Request $request, Shipment $shipment, ShipmentStatusService $statuses): RedirectResponse
    {
        Gate::authorize('shipments.manage');

        $from = $request->validate(['from' => ['required', 'string', Rule::in(array_keys(Shipment::STATUSES))]])['from'];

        try {
            $shipment = $statuses->advance($shipment, $from);
        } catch (ShipmentStatusException $e) {
            return redirect()->route('admin.shipments')->with('shipment_error', $shipment->order->order_no.'：'.$e->getMessage());
        }

        return redirect()->route('admin.shipments')
            ->with('shipment_status', $shipment->order->order_no.' 物流狀態已改為「'.$shipment->statusLabel().'」（測試用，未通知綠界）。');
    }
}
