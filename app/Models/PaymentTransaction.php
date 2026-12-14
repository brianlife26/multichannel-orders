<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'merchant_trade_no', 'trade_no', 'amount', 'status', 'raw_payload', 'received_at'])]
class PaymentTransaction extends Model
{
    /** @var array<string, string> 金流紀錄狀態 */
    public const STATUSES = [
        'pending' => '等待付款',
        'paid' => '付款成功',
        'failed' => '付款失敗',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'raw_payload' => 'array',
            'received_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
