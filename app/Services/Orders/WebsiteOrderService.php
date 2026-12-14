<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 官網下單：建立官網通路的訂單並扣庫存。
 */
class WebsiteOrderService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * 建單、寫品項、扣庫存包在同一個交易裡：庫存不足時整張訂單都不會留下來。
     *
     * 單價與總金額一律從資料庫的商品價格算，不信任前端送來的金額。
     * reserve() 沒有防重複呼叫，所以只在這裡呼叫一次；付款通知流程不要再扣。
     *
     * @param  array{recipient_name: string, recipient_phone: string, recipient_email: string}  $recipient
     * @param  array<int, int>  $quantities  商品 id => 數量，數量 0 的會被略過
     *
     * @throws InsufficientStockException
     */
    public function place(array $recipient, array $quantities): Order
    {
        $quantities = array_filter($quantities, fn (int $quantity) => $quantity > 0);

        return DB::transaction(function () use ($recipient, $quantities) {
            $products = Product::whereIn('id', array_keys($quantities))->get()->keyBy('id');

            $order = Order::create([
                'order_no' => $this->newOrderNo(),
                'channel' => 'website',
                'channel_order_no' => null,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'shipping_status' => 'pending',
                'recipient_name' => $recipient['recipient_name'],
                'recipient_phone' => $recipient['recipient_phone'],
                'recipient_email' => $recipient['recipient_email'],
                'total' => 0,
            ]);

            $total = 0;

            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId];

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $product->price,
                ]);

                $total += $quantity * $product->price;
            }

            $order->update(['total' => $total]);

            $this->inventory->reserve($order);

            return $order;
        });
    }

    /**
     * MO＋年月日時分秒＋4 位亂數，共 18 碼英數字。
     * 綠界的特店交易編號上限 20 碼英數字，之後送單可以直接沿用。
     */
    private function newOrderNo(): string
    {
        return 'MO'.now()->format('ymdHis').Str::padLeft((string) random_int(0, 9999), 4, '0');
    }
}
