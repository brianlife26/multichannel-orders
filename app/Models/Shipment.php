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
}
