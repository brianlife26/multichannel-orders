<?php

namespace App\Services\Inventory;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * 三個通路共用的一份庫存。所有扣庫存都走這裡，不在別處直接改 products.stock。
 */
class InventoryService
{
    /**
     * 依訂單品項扣庫存，每個商品寫一筆庫存異動紀錄。
     *
     * 防超賣的做法：
     * 1. 整段包在交易裡，任何一項不夠就丟例外，交易回滾，一件都不扣。
     * 2. 先用 SELECT ... FOR UPDATE 鎖住要扣的商品列，再讀庫存判斷。
     *    同時進來的另一張訂單會卡在鎖上，等這邊 commit 後才讀到扣過的數字。
     * 3. 依商品 id 由小到大上鎖。兩張訂單都買 A 和 B 時，兩邊都先鎖 A 再鎖 B，
     *    不會出現各拿一把鎖互等的死結。
     *
     * @throws InsufficientStockException
     */
    public function reserve(Order $order): void
    {
        DB::transaction(function () use ($order) {
            // 同一個商品出現在多個品項時先加總，避免逐項檢查都夠、合起來卻不夠。
            $requested = $order->items()->get()
                ->groupBy('product_id')
                ->map(fn ($items) => (int) $items->sum('quantity'))
                ->sortKeys();

            $products = Product::whereIn('id', $requested->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $shortages = [];

            foreach ($requested as $productId => $quantity) {
                $product = $products[$productId];

                if ($product->stock < $quantity) {
                    $shortages[$productId] = [
                        'sku' => $product->sku,
                        'requested' => $quantity,
                        'available' => $product->stock,
                    ];
                }
            }

            if ($shortages !== []) {
                throw new InsufficientStockException($shortages);
            }

            foreach ($requested as $productId => $quantity) {
                $products[$productId]->decrement('stock', $quantity);

                StockMovement::create([
                    'product_id' => $productId,
                    'order_id' => $order->id,
                    'change' => -$quantity,
                    'reason' => StockMovement::REASON_ORDER,
                ]);
            }
        });
    }
}
