<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * demo 用的商品與三通路訂單，全部是假資料。
 * 每個商品先寫一筆期初庫存，再依訂單逐筆扣，所以 stock 永遠等於該商品庫存異動 change 的總和。
 * 已經有商品時整支跳過，重複執行不會產生重複資料；要重來請 migrate:fresh --seed。
 *
 * 不用 factory 與 Faker：demo 主機用 composer install --no-dev 安裝，沒有 Faker。
 * 亂數用固定種子，每天重設出來的商品、通路、狀態、品項都一樣，只有下單時間跟著當天往前推。
 */
class DemoOrderSeeder extends Seeder
{
    public const ORDER_COUNT = 30;

    public const RANDOM_SEED = 20261218;

    public const LOW_STOCK_THRESHOLD = 5;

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

    /** @var list<string> 假的收件人姓名 */
    public const RECIPIENT_NAMES = [
        '張雅婷', '李冠宇', '黃怡君', '吳承恩', '劉家豪', '蔡佩珊',
        '楊志明', '許淑芬', '鄭宇翔', '謝欣怡', '郭俊傑', '洪美玲',
    ];

    private Randomizer $random;

    public function run(): void
    {
        if (Product::exists()) {
            return;
        }

        $this->random = new Randomizer(new Mt19937(self::RANDOM_SEED));

        DB::transaction(function () {
            $products = collect(self::PRODUCTS)->map(function (array $row) {
                $product = new Product([
                    'sku' => $row['sku'],
                    'name' => $row['name'],
                    'price' => $row['price'],
                    'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
                ]);
                // stock 不在 Fillable，期初庫存直接指定，下一行補對應的庫存異動。
                $product->stock = $row['stock'];
                $product->save();

                $product->stockMovements()->create([
                    'change' => $row['stock'],
                    'reason' => StockMovement::REASON_INITIAL,
                ]);

                return $product;
            });

            // 限量商品留著不賣，demo 時拿來示範搶最後一件。
            $sellable = $products->where('sku', '!=', 'LTD-001')->values()->all();

            for ($i = 0; $i < self::ORDER_COUNT; $i++) {
                // 通路輪流分配，確保三個通路都有訂單。
                $channel = array_keys(Order::CHANNELS)[$i % count(Order::CHANNELS)];
                $keys = $this->random->pickArrayKeys($sellable, $this->random->getInt(1, 3));
                $this->createOrder($i, $channel, array_map(fn (int $key) => $sellable[$key], $keys));
            }
        });
    }

    /**
     * @param  list<Product>  $products
     */
    private function createOrder(int $index, string $channel, array $products): void
    {
        $statuses = array_keys(Order::STATUSES);
        $status = $statuses[$this->random->getInt(0, count($statuses) - 1)];
        $createdAt = now()->subMinutes($this->random->getInt(10, 60 * 24 * 30));
        $number = str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);

        $order = new Order([
            // 單號格式和官網下單一致；尾碼用流水號，同一批不會重複。
            'order_no' => 'MO'.$createdAt->format('ymdHis').$number,
            'channel' => $channel,
            'channel_order_no' => $channel === 'website' ? null : strtoupper($channel).'2612'.$number,
            'status' => $status,
            // 蝦皮、momo 由平台收款，匯入時就是已付款；官網訂單未付款只會停在待處理。
            'payment_status' => $channel !== 'website' || $status !== 'pending' ? 'paid' : 'unpaid',
            'shipping_status' => match ($status) {
                'shipped' => 'shipped',
                'completed' => 'delivered',
                default => 'pending',
            },
            'recipient_name' => self::RECIPIENT_NAMES[$index % count(self::RECIPIENT_NAMES)],
            'recipient_phone' => '09'.str_pad((string) $this->random->getInt(0, 99999999), 8, '0', STR_PAD_LEFT),
            'recipient_email' => 'buyer'.($index + 1).'@example.com',
            'total' => 0,
        ]);
        $order->created_at = $createdAt;
        $order->updated_at = $createdAt;
        $order->save();

        $total = 0;

        foreach ($products as $product) {
            $quantity = $this->random->getInt(1, 2);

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
