<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'order_id', 'change', 'reason'])]
class StockMovement extends Model
{
    /** 訂單成立扣庫存 */
    public const REASON_ORDER = 'order';

    /** 後台補貨 */
    public const REASON_ADJUST = 'adjust';

    /** 期初庫存（假資料建立時） */
    public const REASON_INITIAL = 'initial';

    /** @var array<string, string> 原因代號 => 畫面顯示文字 */
    public const REASONS = [
        self::REASON_ORDER => '訂單扣庫存',
        self::REASON_ADJUST => '補貨',
        self::REASON_INITIAL => '期初庫存',
    ];

    protected function casts(): array
    {
        return [
            'change' => 'integer',
        ];
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
