<?php

namespace App\Services\Inventory;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Notifications\Notifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 三個通路共用的一份庫存。所有庫存增減都走這裡，不在別處直接改 products.stock。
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

            $crossed = [];

            foreach ($requested as $productId => $quantity) {
                $product = $products[$productId];
                $wasLow = $product->isLowStock();

                // decrement 也會更新模型上的 stock，下面的 isLowStock() 讀到的是扣過的數字。
                $product->decrement('stock', $quantity);

                StockMovement::create([
                    'product_id' => $productId,
                    'order_id' => $order->id,
                    'change' => -$quantity,
                    'reason' => StockMovement::REASON_ORDER,
                ]);

                // 只在這次跨過門檻時提醒；原本就已經偏低的商品繼續賣不再重送。
                if (! $wasLow && $product->isLowStock()) {
                    $crossed[] = $product;
                }
            }

            if ($crossed !== []) {
                // 交易提交後才送：外層還有交易時（例如官網下單、CSV 匯入），等最外層 commit 才送；
                // 回滾就不送。
                DB::afterCommit(function () use ($crossed, $order) {
                    $notifier = app(Notifier::class);

                    foreach ($crossed as $product) {
                        $notifier->notifyLowStock($product, $order);
                    }
                });
            }
        });
    }

    /**
     * 補貨：增加一個商品的庫存，並寫一筆庫存異動紀錄。
     *
     * 和 reserve() 鎖同一列，補貨和扣庫存同時進來時會排隊，兩邊的數字都算得到。
     * 本身沒有防重複呼叫，表單重複送出由 Controller 擋。
     */
    public function restock(Product $product, int $quantity): StockMovement
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException("補貨數量必須是正整數，收到 {$quantity}。");
        }

        return DB::transaction(function () use ($product, $quantity) {
            // 傳進來的 $product 可能是舊的，鎖住後重讀一次。
            $locked = Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $locked->increment('stock', $quantity);

            return $locked->stockMovements()->create([
                'change' => $quantity,
                'reason' => StockMovement::REASON_ADJUST,
            ]);
        });
    }

    /**
     * 目前庫存在門檻以下（含等於門檻）的商品，給後台橫幅用。
     *
     * @return Collection<int, Product>
     */
    public function lowStockProducts(): Collection
    {
        return Product::query()
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->orderBy('stock')
            ->orderBy('sku')
            ->get(['id', 'sku', 'name', 'stock', 'low_stock_threshold']);
    }
}
