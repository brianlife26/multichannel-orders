<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Services\Payment\CheckMacValue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 綠界文件公開的測試特店帳號。
    config()->set('services.ecpay', [
        'merchant_id' => '3002607',
        'hash_key' => 'pwFHCqoQZGmho4w6',
        'hash_iv' => 'EkRm7iFT261dpevs',
        'checkout_url' => 'https://payment-stage.ecpay.com.tw/Cashier/AioCheckOut/V5',
    ]);
});

/** 建一張官網訂單，含兩項商品，總額 2 x 300 + 1200。 */
function websiteOrder(array $attributes = []): Order
{
    $order = Order::factory()->create(array_merge([
        'order_no' => 'MO2612141200001234',
        'channel' => 'website',
        'channel_order_no' => null,
        'payment_status' => 'unpaid',
        'total' => 1800,
    ], $attributes));

    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => Product::factory()->create(['name' => '帆布托特包 #1', 'price' => 300])->id,
        'quantity' => 2,
        'unit_price' => 300,
    ]);
    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => Product::factory()->create(['name' => '保溫杯', 'price' => 1200])->id,
        'quantity' => 1,
        'unit_price' => 1200,
    ]);

    return $order;
}

function payUrl(Order $order): string
{
    return URL::signedRoute('storefront.orders.pay', ['order' => $order->order_no]);
}

/** 從自動送出表單的 HTML 取出隱藏欄位。 */
function formFields(string $html): array
{
    preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);

    return collect($matches)->mapWithKeys(fn ($m) => [$m[1] => html_entity_decode($m[2], ENT_QUOTES)])->all();
}

test('按付款：開一筆等待付款的金流紀錄，表單送往綠界測試環境，檢查碼正確', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 04:30:00', 'UTC'));
    $order = websiteOrder();

    $response = $this->post(payUrl($order))->assertOk();

    $response->assertSee('action="https://payment-stage.ecpay.com.tw/Cashier/AioCheckOut/V5"', false);
    $fields = formFields($response->getContent());

    $transaction = PaymentTransaction::sole();
    expect($transaction->order_id)->toBe($order->id)
        ->and($transaction->merchant_trade_no)->toBe('MO261214120000123401')
        ->and($transaction->amount)->toBe(1800)
        ->and($transaction->status)->toBe('pending')
        ->and($transaction->received_at)->toBeNull();

    expect($fields)->toMatchArray([
        'MerchantID' => '3002607',
        'MerchantTradeNo' => 'MO261214120000123401',
        // UTC 04:30 是台灣 12:30。
        'MerchantTradeDate' => '2026/12/14 12:30:00',
        'PaymentType' => 'aio',
        'TotalAmount' => '1800',
        // 名稱裡的 # 換成全形，避免被綠界當成商品分隔。
        'ItemName' => '帆布托特包 ＃1 x 2#保溫杯 x 1',
        'ReturnURL' => url('/payments/ecpay/notify'),
        'ChoosePayment' => 'Credit',
        'EncryptType' => '1',
    ]);
    expect(strlen($fields['MerchantTradeNo']))->toBeLessThanOrEqual(20);
    expect($fields['ClientBackURL'])->toBe(URL::signedRoute('storefront.orders.show', ['order' => $order->order_no]));

    // 用同一組金鑰重算，檢查碼要對得上；HashKey、HashIV 不能出現在頁面上。
    expect((new CheckMacValue('pwFHCqoQZGmho4w6', 'EkRm7iFT261dpevs'))->verify($fields))->toBeTrue();
    $response->assertDontSee('pwFHCqoQZGmho4w6')->assertDontSee('EkRm7iFT261dpevs');
});

test('同一張訂單再按一次付款，用新的特店交易編號', function () {
    $order = websiteOrder();

    $this->post(payUrl($order))->assertOk();
    $this->post(payUrl($order))->assertOk();

    expect(PaymentTransaction::orderBy('id')->pluck('merchant_trade_no')->all())
        ->toBe(['MO261214120000123401', 'MO261214120000123402']);
});

test('已付款的訂單不能再付，導回訂單頁顯示原因', function () {
    $order = websiteOrder(['payment_status' => 'paid']);

    $this->post(payUrl($order))
        ->assertRedirect(URL::signedRoute('storefront.orders.show', ['order' => $order->order_no]))
        ->assertSessionHas('payment_error', '這張訂單已經付款完成。');

    expect(PaymentTransaction::count())->toBe(0);
});

test('沒有簽章不能按付款', function () {
    $order = websiteOrder();

    $this->post("/shop/orders/{$order->order_no}/payments")->assertForbidden();

    expect(PaymentTransaction::count())->toBe(0);
});

test('非官網通路的訂單即使有簽章也回 404', function () {
    $order = websiteOrder(['channel' => 'shopee', 'channel_order_no' => 'SP001']);

    $this->post(payUrl($order))->assertNotFound();

    expect(PaymentTransaction::count())->toBe(0);
});

test('訂單頁：未付款顯示付款按鈕，已付款不顯示', function () {
    $unpaid = websiteOrder();
    $paid = websiteOrder(['order_no' => 'MO2612141200005678', 'payment_status' => 'paid']);

    $this->get(URL::signedRoute('storefront.orders.show', ['order' => $unpaid->order_no]))
        ->assertOk()->assertSee('前往綠界付款');
    $this->get(URL::signedRoute('storefront.orders.show', ['order' => $paid->order_no]))
        ->assertOk()->assertDontSee('前往綠界付款');
});

test('沒設定綠界金鑰時直接報錯，不送出沒有檢查碼的表單', function () {
    config()->set('services.ecpay.hash_key', null);
    $this->withoutExceptionHandling();

    expect(fn () => $this->post(payUrl(websiteOrder())))
        ->toThrow(RuntimeException::class, 'services.ecpay.hash_key');
});
