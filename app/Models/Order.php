<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'order_no', 'channel', 'channel_order_no',
    'status', 'payment_status', 'shipping_status',
    'recipient_name', 'recipient_phone', 'recipient_email', 'total',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** @var array<string, string> 通路代號 => 畫面顯示名稱 */
    public const CHANNELS = [
        'website' => '官網',
        'shopee' => '蝦皮',
        'momo' => 'momo',
    ];

    /** @var array<string, string> 訂單狀態 */
    public const STATUSES = [
        'pending' => '待處理',
        'processing' => '處理中',
        'shipped' => '已出貨',
        'completed' => '已完成',
        'cancelled' => '已取消',
    ];

    /** @var array<string, string> 付款狀態 */
    public const PAYMENT_STATUSES = [
        'unpaid' => '未付款',
        'paid' => '已付款',
        'failed' => '付款失敗',
    ];

    /** @var array<string, string> 出貨狀態 */
    public const SHIPPING_STATUSES = [
        'pending' => '未出貨',
        'shipped' => '已出貨',
        'delivered' => '已送達',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? $this->channel;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
