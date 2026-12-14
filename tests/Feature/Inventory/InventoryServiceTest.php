<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 建一張訂單，品項是 [商品, 數量] 的清單。
 *
 * @param  list<array{0: Product, 1: int}>  $lines
 */
function orderWith(array $lines): Order
{
    $order = Order::factory()->create();

    foreach ($lines as [$product, $quantity]) {
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);
    }

    return $order;
}

test('庫存足夠時每個商品都扣掉，並各寫一筆庫存異動', function () {
    $a = Product::factory()->stock(10)->create();
    $b = Product::factory()->stock(1)->create();
    $order = orderWith([[$a, 3], [$b, 1]]);

    app(InventoryService::class)->reserve($order);

    expect($a->fresh()->stock)->toBe(7)
        ->and($b->fresh()->stock)->toBe(0)
        ->and($order->stockMovements()->orderBy('product_id')->get(['product_id', 'change', 'reason'])->toArray())
        ->toEqual([
            ['product_id' => $a->id, 'change' => -3, 'reason' => StockMovement::REASON_ORDER],
            ['product_id' => $b->id, 'change' => -1, 'reason' => StockMovement::REASON_ORDER],
        ]);
});

test('任何一項不夠就整筆不扣，也不寫庫存異動', function () {
    $a = Product::factory()->stock(10)->create();
    $b = Product::factory()->stock(1)->create();
    $order = orderWith([[$a, 3], [$b, 2]]);

    expect(fn () => app(InventoryService::class)->reserve($order))
        ->toThrow(InsufficientStockException::class);

    expect($a->fresh()->stock)->toBe(10)
        ->and($b->fresh()->stock)->toBe(1)
        ->and(StockMovement::count())->toBe(0);
});

test('例外帶出缺貨明細', function () {
    $a = Product::factory()->stock(10)->create(['sku' => 'OK-1']);
    $b = Product::factory()->stock(1)->create(['sku' => 'SHORT-1']);
    $order = orderWith([[$a, 3], [$b, 2]]);

    try {
        app(InventoryService::class)->reserve($order);
        $this->fail('應該丟出庫存不足例外');
    } catch (InsufficientStockException $e) {
        expect($e->shortages)->toBe([
            $b->id => ['sku' => 'SHORT-1', 'requested' => 2, 'available' => 1],
        ])->and($e->getMessage())->toContain('SHORT-1 需要 2 件，只剩 1 件');
    }
});

test('同一個商品分在多個品項時合併計算', function () {
    $a = Product::factory()->stock(3)->create();
    $order = orderWith([[$a, 2], [$a, 2]]);

    expect(fn () => app(InventoryService::class)->reserve($order))
        ->toThrow(InsufficientStockException::class);

    expect($a->fresh()->stock)->toBe(3);
});

test('同一個商品多個品項、庫存夠時合併成一筆異動', function () {
    $a = Product::factory()->stock(5)->create();
    $order = orderWith([[$a, 2], [$a, 3]]);

    app(InventoryService::class)->reserve($order);

    expect($a->fresh()->stock)->toBe(0)
        ->and($order->stockMovements()->pluck('change')->all())->toBe([-5]);
});
