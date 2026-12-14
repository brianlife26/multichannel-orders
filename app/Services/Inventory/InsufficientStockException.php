<?php

namespace App\Services\Inventory;

use RuntimeException;

/**
 * 訂單裡有任何一項商品庫存不夠。丟出時整張訂單一件都沒有扣。
 */
class InsufficientStockException extends RuntimeException
{
    /**
     * @param  array<int, array{sku: string, requested: int, available: int}>  $shortages  商品 id => 缺貨明細
     */
    public function __construct(public readonly array $shortages)
    {
        $lines = array_map(
            fn (array $s) => "{$s['sku']} 需要 {$s['requested']} 件，只剩 {$s['available']} 件",
            $shortages,
        );

        parent::__construct('庫存不足：'.implode('；', $lines));
    }
}
