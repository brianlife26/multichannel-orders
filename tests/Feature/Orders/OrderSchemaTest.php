<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Database\Seeders\DemoOrderSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('假資料涵蓋三個通路，每張訂單都有品項且總額等於品項小計', function () {
    $this->seed(DemoOrderSeeder::class);

    $orders = Order::with('items')->get();

    expect(Product::count())->toBe(count(DemoOrderSeeder::PRODUCTS))
        ->and($orders)->toHaveCount(DemoOrderSeeder::ORDER_COUNT)
        ->and($orders->pluck('channel')->unique()->sort()->values()->all())
        ->toEqual(collect(Order::CHANNELS)->keys()->sort()->values()->all());

    $orders->each(function (Order $order) {
        expect($order->items)->not->toBeEmpty()
            ->and($order->total)->toBe($order->items->sum(fn (OrderItem $item) => $item->subtotal()))
            ->and(array_keys(Order::CHANNELS))->toContain($order->channel);
    });
});

test('假資料的商品庫存等於庫存異動紀錄的總和', function () {
    $this->seed(DemoOrderSeeder::class);

    Product::all()->each(function (Product $product) {
        expect($product->stock)->toBe((int) $product->stockMovements()->sum('change'));
    });
});

test('假資料重複執行不會產生重複資料', function () {
    $this->seed(DemoOrderSeeder::class);
    $this->seed(DemoOrderSeeder::class);

    expect(Product::count())->toBe(count(DemoOrderSeeder::PRODUCTS))
        ->and(Order::count())->toBe(DemoOrderSeeder::ORDER_COUNT);
});

test('同一通路的同一個通路訂單號只能有一筆，官網訂單可以都沒有通路訂單號', function () {
    Order::factory()->create(['channel' => 'shopee', 'channel_order_no' => 'SHOPEE001']);
    Order::factory()->count(2)->create(['channel' => 'website', 'channel_order_no' => null]);
    Order::factory()->create(['channel' => 'momo', 'channel_order_no' => 'SHOPEE001']);

    expect(fn () => Order::factory()->create(['channel' => 'shopee', 'channel_order_no' => 'SHOPEE001']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('資料庫不允許庫存變成負數', function () {
    $product = Product::factory()->stock(0)->create();

    expect(fn () => DB::table('products')->where('id', $product->id)->decrement('stock'))
        ->toThrow(QueryException::class);
});

test('庫存不能從表單批次寫入', function () {
    $product = Product::factory()->stock(3)->create();

    $product->fill(['stock' => 999, 'name' => '新名稱'])->save();

    expect($product->fresh()->stock)->toBe(3)
        ->and($product->fresh()->name)->toBe('新名稱');
});
