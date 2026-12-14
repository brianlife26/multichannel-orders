<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * demo 用的商品與三通路訂單，全部是假資料。
 * 每個商品先寫一筆期初庫存，再依訂單逐筆扣，所以 stock 永遠等於該商品庫存異動 change 的總和。
 * 已經有商品時整支跳過，重複執行不會產生重複資料；要重來請 migrate:fresh --seed。
 */
class DemoOrderSeeder extends Seeder
{
    public const ORDER_COUNT = 30;

    /** @var list<array{sku: string, name: string, price: int, stock: int}> */
    public const PRODUCTS = [
        ['sku' => 'BAG-001', 'name' => '帆布托特包', 'price' => 890, 'stock' => 40],
        ['sku' => 'CUP-001', 'name' => '不鏽鋼保溫杯', 'price' => 650, 'stock' => 60],
        ['sku' => 'SOAP-001', 'name' => '手工冷製皂', 'price' => 280, 'stock' => 120],
        ['sku' => 'CNDL-001', 'name' => '大豆香氛蠟燭', 'price' => 480, 'stock' => 30],
        ['sku' => 'PILW-001', 'name' => '亞麻抱枕套', 'price' => 720, 'stock' => 25],
        ['sku' => 'NOTE-001', 'name' => '手工線裝筆記本', 'price' => 350, 'stock' => 80],
        ['sku' => 'TEA-001', 'name' => '台灣烏龍茶包', 'price' => 420, 'stock' => 50],
        // 最後一件：超賣情境與低庫存提醒都用得到。
        ['sku' => 'LTD-001', 'name' => '限量聯名馬克杯', 'price' => 990, 'stock' => 1],
    ];

    public function run(): void
    {
        if (Product::exists()) {
            return;
        }

        DB::transaction(function () {
            $products = collect(self::PRODUCTS)->map(function (array $row) {
                $product = Product::factory()->stock($row['stock'])->create([
                    'sku' => $row['sku'],
                    'name' => $row['name'],
                    'price' => $row['price'],
                ]);

                $product->stockMovements()->create([
                    'change' => $row['stock'],
                    'reason' => StockMovement::REASON_INITIAL,
                ]);

                return $product;
            });

            // 限量商品留著不賣，demo 時拿來示範搶最後一件。
            $sellable = $products->where('sku', '!=', 'LTD-001')->values();

            for ($i = 0; $i < self::ORDER_COUNT; $i++) {
                // 通路輪流分配，確保三個通路都有訂單。
                $channel = array_keys(Order::CHANNELS)[$i % count(Order::CHANNELS)];
                $this->createOrder($channel, $sellable->random(fake()->numberBetween(1, 3)));
            }
        });
    }

    /**
     * @param  iterable<Product>  $products
     */
    private function createOrder(string $channel, iterable $products): void
    {
        $status = fake()->randomElement(array_keys(Order::STATUSES));
        $createdAt = now()->subMinutes(fake()->numberBetween(10, 60 * 24 * 30));

        $order = Order::factory()->channel($channel)->status($status)->create([
            // 蝦皮、momo 由平台收款，匯入時就是已付款；官網訂單未付款只會停在待處理。
            'payment_status' => $channel !== 'website' || $status !== 'pending' ? 'paid' : 'unpaid',
            'shipping_status' => match ($status) {
                'shipped' => 'shipped',
                'completed' => 'delivered',
                default => 'pending',
            },
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $total = 0;

        foreach ($products as $product) {
            $quantity = fake()->numberBetween(1, 2);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_price' => $product->price,
            ]);

            $total += $quantity * $product->price;

            // 已取消的訂單不扣庫存。
            if ($status !== 'cancelled') {
                $product->decrement('stock', $quantity);
                $order->stockMovements()->create([
                    'product_id' => $product->id,
                    'change' => -$quantity,
                    'reason' => StockMovement::REASON_ORDER,
                ]);
            }
        }

        $order->update(['total' => $total]);
    }
}
