<?php

namespace App\Services\Logistics;

use App\Models\Shipment;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * 物流狀態「測試用」推進：已建立物流單 → 配送中 → 已到店 → 已取貨。
 *
 * 綠界測試環境不發物流狀態通知，本機也收不到，所以這裡不呼叫綠界，只在本機資料庫模擬狀態變化，
 * 後台按鈕一律標明「測試用」（SDD 業務規則）。訂單出貨狀態依 Shipment::ORDER_SHIPPING_STATUS 同步。
 */
class ShipmentStatusService
{
    /**
     * @param  string  $from  畫面上看到的目前狀態。和資料庫不同代表別人已經推進過，不再往下推，避免連按兩次跳兩關。
     *
     * @throws ShipmentStatusException
     */
    public function advance(Shipment $shipment, string $from): Shipment
    {
        return DB::transaction(function () use ($shipment, $from) {
            $shipment = Shipment::whereKey($shipment->id)->lockForUpdate()->with('order')->firstOrFail();

            if ($shipment->logistics_no === null) {
                throw new ShipmentStatusException('還沒建立物流單，不能推進物流狀態。');
            }

            if ($shipment->status !== $from) {
                throw new ShipmentStatusException('物流狀態已經是「'.$shipment->statusLabel().'」，畫面上的資料是舊的，請重新整理後再按。');
            }

            $next = $shipment->nextStatus();

            if ($next === null) {
                throw new ShipmentStatusException('物流狀態已經是「'.$shipment->statusLabel().'」，沒有下一步了。');
            }

            $shipment->update(['status' => $next]);

            if (isset(Shipment::ORDER_SHIPPING_STATUS[$next])) {
                $shipment->order->update(['shipping_status' => Shipment::ORDER_SHIPPING_STATUS[$next]]);
            }

            if ($next === 'in_transit') {
                // 推進到配送中＝出貨，只會發生一次（狀態只能往下一步）。交易提交後才送通知。
                $order = $shipment->order;
                DB::afterCommit(fn () => app(Notifier::class)->send($order, 'shipped'));
            }

            return $shipment;
        });
    }
}
