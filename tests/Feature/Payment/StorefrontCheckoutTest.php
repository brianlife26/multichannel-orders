<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

/** 合格的收件資料，個別測試再覆寫要測的欄位。 */
function recipient(array $overrides = []): array
{
    return array_merge([
        'recipient_name' => '王小明',
        'recipient_phone' => '0912345678',
        'recipient_email' => 'buyer@example.com',
    ], $overrides);
}

test('下單頁不用登入就能打開，列出商品並標示售完', function () {
    $inStock = Product::factory()->stock(3)->create(['name' => '帆布托特包 01號']);
    $soldOut = Product::factory()->stock(0)->create(['name' => '保溫杯 02號']);

    $this->get('/shop')
        ->assertOk()
        ->assertSee($inStock->name)
        ->assertSee($soldOut->name)
        ->assertSee('已售完');
});

test('下單成功：建立官網訂單、品項、依資料庫價格算總額，並扣庫存', function () {
    $a = Product::factory()->stock(10)->create(['price' => 300]);
    $b = Product::factory()->stock(5)->create(['price' => 1200]);

    $response = $this->post('/shop/orders', recipient([
        'quantities' => [$a->id => 2, $b->id => 1],
        // 前端塞的金額要被忽略。
        'total' => 1,
    ]));

    $order = Order::sole();

    expect($order->channel)->toBe('website')
        ->and($order->channel_order_no)->toBeNull()
        ->and($order->status)->toBe('pending')
        ->and($order->payment_status)->toBe('unpaid')
        ->and($order->shipping_status)->toBe('pending')
        ->and($order->recipient_name)->toBe('王小明')
        ->and($order->total)->toBe(2 * 300 + 1200)
        ->and($order->order_no)->toMatch('/^MO\d{16}$/')
        ->and($order->items)->toHaveCount(2)
        ->and($order->items->firstWhere('product_id', $a->id)->unit_price)->toBe(300)
        ->and($a->fresh()->stock)->toBe(8)
        ->and($b->fresh()->stock)->toBe(4);

    // 只扣一次：每個商品剛好一筆庫存異動。
    expect(StockMovement::where('order_id', $order->id)->count())->toBe(2);

    $response->assertRedirect(URL::signedRoute('storefront.orders.show', ['order' => $order->order_no]));
    $this->get($response->headers->get('Location'))
        ->assertOk()
        ->assertSee($order->order_no)
        ->assertSee('NT$ 1,800');
});

test('數量 0 或空白的商品不會變成品項', function () {
    $a = Product::factory()->stock(10)->create();
    $b = Product::factory()->stock(10)->create();
    $c = Product::factory()->stock(10)->create();

    $this->post('/shop/orders', recipient(['quantities' => [$a->id => 1, $b->id => 0, $c->id => '']]))
        ->assertRedirect();

    expect(Order::sole()->items->pluck('product_id')->all())->toBe([$a->id])
        ->and($b->fresh()->stock)->toBe(10)
        ->and($c->fresh()->stock)->toBe(10);
});

test('任一商品庫存不足：整張訂單不成立，一件都不扣，回下單頁顯示缺貨', function () {
    $a = Product::factory()->stock(10)->create();
    $b = Product::factory()->stock(1)->create(['sku' => 'LTD-TEST']);

    $this->from('/shop')
        ->post('/shop/orders', recipient(['quantities' => [$a->id => 2, $b->id => 2]]))
        ->assertRedirect('/shop')
        ->assertSessionHasErrors(['quantities' => '庫存不足：LTD-TEST 需要 2 件，只剩 1 件']);

    expect(Order::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0)
        ->and($a->fresh()->stock)->toBe(10)
        ->and($b->fresh()->stock)->toBe(1);
});

test('一件都沒選、或帶了不存在的商品 id，都不建單也不扣庫存', function (string $case) {
    $product = Product::factory()->stock(10)->create();

    $quantities = match ($case) {
        'none' => [$product->id => 0],
        'unknown' => [$product->id => 1, $product->id + 1000 => 1],
    };

    $this->post('/shop/orders', recipient(['quantities' => $quantities]))
        ->assertSessionHasErrors('quantities');

    expect(Order::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(10);
})->with(['none', 'unknown']);

test('收件資料不合格時擋下', function (array $overrides, string $field) {
    $product = Product::factory()->stock(50)->create();

    $this->post('/shop/orders', recipient($overrides + ['quantities' => [$product->id => 1]]))
        ->assertSessionHasErrors($field);

    expect(Order::count())->toBe(0);
})->with([
    '沒填姓名' => [['recipient_name' => ''], 'recipient_name'],
    '手機格式錯' => [['recipient_phone' => '12345'], 'recipient_phone'],
    'Email 格式錯' => [['recipient_email' => 'not-an-email'], 'recipient_email'],
]);

test('數量超過上限、負數或不是整數時擋下', function (mixed $quantity) {
    $product = Product::factory()->stock(50)->create();

    $this->post('/shop/orders', recipient(['quantities' => [$product->id => $quantity]]))
        ->assertSessionHasErrors("quantities.{$product->id}");

    expect(Order::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(50);
})->with([
    '超過上限' => 11,
    '負數' => -1,
    '小數' => 1.5,
    '文字' => 'abc',
]);

test('訂單頁沒有簽章就打不開，非官網訂單就算有簽章也看不到', function () {
    $website = Order::factory()->create();
    $shopee = Order::factory()->channel('shopee')->create();

    $this->get(route('storefront.orders.show', ['order' => $website->order_no]))->assertForbidden();
    $this->get(URL::signedRoute('storefront.orders.show', ['order' => $shopee->order_no]))->assertNotFound();
});
