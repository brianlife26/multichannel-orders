<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Inventory\InventoryService;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('補貨增加庫存，並寫一筆沒有訂單的異動紀錄', function () {
    $product = Product::factory()->stock(3)->create();
    $other = Product::factory()->stock(8)->create();

    app(InventoryService::class)->restock($product, 20);

    expect($product->fresh()->stock)->toBe(23)
        ->and($other->fresh()->stock)->toBe(8)
        ->and(StockMovement::all(['product_id', 'order_id', 'change', 'reason'])->toArray())->toEqual([
            ['product_id' => $product->id, 'order_id' => null, 'change' => 20, 'reason' => StockMovement::REASON_ADJUST],
        ]);
});

test('傳進來的商品資料是舊的，也以資料庫目前的庫存往上加', function () {
    $stale = Product::factory()->stock(10)->create();
    Product::whereKey($stale->id)->decrement('stock', 4);

    app(InventoryService::class)->restock($stale, 5);

    expect($stale->fresh()->stock)->toBe(11);
});

test('數量小於 1 丟例外，庫存和異動紀錄都不變', function (int $quantity) {
    $product = Product::factory()->stock(3)->create();

    expect(fn () => app(InventoryService::class)->restock($product, $quantity))
        ->toThrow(InvalidArgumentException::class);

    expect($product->fresh()->stock)->toBe(3)
        ->and(StockMovement::count())->toBe(0);
})->with([0, -5]);

test('補貨超過門檻後，再次跌破門檻會重新提醒', function () {
    $this->mock(Notifier::class)->shouldReceive('notifyLowStock')->twice();

    $product = Product::factory()->stock(6)->create(['low_stock_threshold' => 5]);
    $sell = function (int $quantity) use ($product) {
        $order = Order::factory()->create();
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity]);
        app(InventoryService::class)->reserve($order);
    };

    $sell(1);
    app(InventoryService::class)->restock($product, 5);
    $sell(5);

    expect($product->fresh()->stock)->toBe(5);
});
