<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'logistics_type', 'store_id', 'store_name', 'logistics_no', 'status'])]
class Shipment extends Model
{
    /** @var array<string, string> 綠界物流子類型 => 畫面顯示名稱。測試帳號只開 B2C 全家。 */
    public const LOGISTICS_TYPES = [
        'FAMI' => '全家',
    ];

    /** @var array<string, string> 物流狀態 */
    public const STATUSES = [
        'store_selected' => '已選門市',
        'created' => '已建立物流單',
        'in_transit' => '配送中',
        'arrived' => '已到店',
        'picked_up' => '已取貨',
    ];

    /**
     * 後台「測試用」按鈕能推進的下一個狀態，只能往下一步，不能倒退或跳關。
     * 綠界測試環境不發物流狀態通知，所以建單之後的狀態都靠這組按鈕模擬（見 docs/ECPAY-LOGISTICS.md）。
     *
     * @var array<string, string>
     */
    public const NEXT_STATUS = [
        'created' => 'in_transit',
        'in_transit' => 'arrived',
        'arrived' => 'picked_up',
    ];

    /**
     * 物流狀態推進後，訂單出貨狀態（orders.shipping_status）跟著改成的值；不在表內的不改。
     *
     * @var array<string, string>
     */
    public const ORDER_SHIPPING_STATUS = [
        'in_transit' => 'shipped',
        'picked_up' => 'delivered',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function logisticsTypeLabel(): string
    {
        return self::LOGISTICS_TYPES[$this->logistics_type] ?? $this->logistics_type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** 下一個可推進的狀態；沒有就回 null（還沒建物流單，或已取貨）。 */
    public function nextStatus(): ?string
    {
        return self::NEXT_STATUS[$this->status] ?? null;
    }
}
