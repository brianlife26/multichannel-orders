<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'product_id', 'channel', 'recipient', 'event', 'status', 'error', 'sent_at'])]
class NotificationLog extends Model
{
    /** @var array<string, string> 通知紀錄狀態 */
    public const STATUSES = [
        'sent' => '已送出',
        'failed' => '送出失敗',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** 低庫存提醒的商品；訂單通知為 null。 */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
