<?php

use App\Http\Controllers\Storefront\PaymentController;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Payment\CheckMacValue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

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

/** 一張未付款的官網訂單，加一筆送單時開的 pending 金流紀錄。 */
function pendingPayment(string $orderNo = 'MO2612141200001234', string $attempt = '01', int $total = 1800): PaymentTransaction
{
    $order = Order::where('order_no', $orderNo)->first() ?? Order::factory()->create([
        'order_no' => $orderNo,
        'channel' => 'website',
        'channel_order_no' => null,
        'payment_status' => 'unpaid',
        'total' => $total,
    ]);

    return PaymentTransaction::create([
        'order_id' => $order->id,
        'merchant_trade_no' => $orderNo.$attempt,
        'amount' => $total,
        'status' => 'pending',
    ]);
}

/** 照綠界付款結果通知的欄位組一筆，並用測試金鑰簽上檢查碼。 */
function signedNotification(PaymentTransaction $transaction, array $overrides = []): array
{
    $payload = array_merge([
        'MerchantID' => '3002607',
        'MerchantTradeNo' => $transaction->merchant_trade_no,
        'StoreID' => '',
        'RtnCode' => '1',
        'RtnMsg' => '交易成功',
        'TradeNo' => '2612141530123456',
        'TradeAmt' => (string) $transaction->amount,
        'PaymentDate' => '2026/12/14 15:30:45',
        'PaymentType' => 'Credit_CreditCard',
        'PaymentTypeChargeFee' => '36',
        'TradeDate' => '2026/12/14 15:29:10',
        'SimulatePaid' => '0',
        'CustomField1' => '',
        'CustomField2' => '',
        'CustomField3' => '',
        'CustomField4' => '',
    ], $overrides);

    $payload['CheckMacValue'] = (new CheckMacValue('pwFHCqoQZGmho4w6', 'EkRm7iFT261dpevs'))->generate($payload);

    return $payload;
}

/** MySQL 的 JSON 欄位會重排 key；排好再嚴格比對（toEqual 會把 '' 和 null 當成相等）。 */
function sortedKeys(array $values): array
{
    ksort($values);

    return $values;
}

it('付款成功的通知：回 1|OK，金流紀錄記下綠界交易編號，訂單改成已付款', function () {
    $transaction = pendingPayment();
    $payload = signedNotification($transaction);

    $response = $this->post(PaymentController::NOTIFY_PATH, $payload);

    $response->assertOk();
    expect($response->getContent())->toBe('1|OK')
        ->and($response->headers->get('Content-Type'))->toStartWith('text/plain');

    $transaction->refresh();
    expect($transaction->status)->toBe('paid')
        ->and($transaction->trade_no)->toBe('2612141530123456')
        ->and($transaction->received_at)->not->toBeNull()
        ->and(sortedKeys($transaction->raw_payload))->toBe(sortedKeys($payload))
        ->and($transaction->order->payment_status)->toBe('paid');
});

it('欄位前後有空白時照原值驗證檢查碼，存下的通知和送來的一字不差', function () {
    $transaction = pendingPayment();
    $payload = signedNotification($transaction, ['RtnMsg' => ' 交易成功 ', 'CustomField1' => '']);

    $response = $this->post(PaymentController::NOTIFY_PATH, $payload);

    expect($response->getContent())->toBe('1|OK')
        ->and(sortedKeys($transaction->refresh()->raw_payload))->toBe(sortedKeys($payload));
});

it('其他路徑仍然會去頭尾空白（只有付款通知跳過）', function () {
    $request = Request::create('/shop/orders', 'POST', ['recipient_name' => '  王小明  ']);

    (new TrimStrings)->handle($request, fn ($r) => $r);

    expect($request->input('recipient_name'))->toBe('王小明');
});

it('付款通知路徑排除 CSRF，其他路徑沒有被一起排除', function () {
    $excluded = app(PreventRequestForgery::class)->getExcludedPaths();

    expect($excluded)->toContain('payments/ecpay/notify')
        ->and($excluded)->not->toContain('*')
        ->and($excluded)->not->toContain('shop/*');
});

it('檢查碼不對：回 0| 與 400，什麼都不改', function () {
    $transaction = pendingPayment();
    $payload = signedNotification($transaction);
    $payload['TradeAmt'] = '1';   // 改了欄位但沒重算檢查碼

    $response = $this->post(PaymentController::NOTIFY_PATH, $payload);

    $response->assertStatus(400);
    expect($response->getContent())->toBe('0|CheckMacValue error');

    $transaction->refresh();
    expect($transaction->status)->toBe('pending')
        ->and($transaction->trade_no)->toBeNull()
        ->and($transaction->received_at)->toBeNull()
        ->and($transaction->order->payment_status)->toBe('unpaid');
});

it('沒有檢查碼：回 400', function () {
    $transaction = pendingPayment();
    $payload = signedNotification($transaction);
    unset($payload['CheckMacValue']);

    $this->post(PaymentController::NOTIFY_PATH, $payload)->assertStatus(400);

    expect($transaction->refresh()->status)->toBe('pending');
});

it('特店編號不是本站的：回 400，不改資料', function () {
    $transaction = pendingPayment();

    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction, ['MerchantID' => '2000132']));

    $response->assertStatus(400);
    expect($response->getContent())->toBe('0|MerchantID mismatch')
        ->and($transaction->refresh()->status)->toBe('pending');
});

it('找不到特店交易編號：回 400', function () {
    $transaction = pendingPayment();

    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction, ['MerchantTradeNo' => 'MO261214120000999901']));

    $response->assertStatus(400);
    expect($response->getContent())->toBe('0|MerchantTradeNo not found');
});

it('綠界交易編號已記在別筆金流紀錄：回 400，這筆不改', function () {
    $first = pendingPayment('MO2612141200001234', '01');
    $this->post(PaymentController::NOTIFY_PATH, signedNotification($first))->assertOk();

    $second = pendingPayment('MO2612141200005678', '01');
    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($second));   // 同一個 TradeNo

    $response->assertStatus(400);
    expect($response->getContent())->toBe('0|TradeNo already used');

    $second->refresh();
    expect($second->status)->toBe('pending')
        ->and($second->trade_no)->toBeNull()
        ->and($second->order->payment_status)->toBe('unpaid');
});

it('資料庫對綠界交易編號有唯一索引', function () {
    $first = pendingPayment('MO2612141200001234', '01');
    $second = pendingPayment('MO2612141200001234', '02');

    $first->update(['trade_no' => '2612141530123456']);

    expect(fn () => $second->update(['trade_no' => '2612141530123456']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('付款失敗的通知：回 1|OK，金流紀錄記為失敗，訂單改成付款失敗', function () {
    $transaction = pendingPayment();

    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction, [
        'RtnCode' => '10100248',
        'RtnMsg' => '拒絕交易',
    ]));

    expect($response->getContent())->toBe('1|OK');

    $transaction->refresh();
    expect($transaction->status)->toBe('failed')
        ->and($transaction->trade_no)->toBe('2612141530123456')
        ->and($transaction->received_at)->not->toBeNull()
        ->and($transaction->order->payment_status)->toBe('failed');
});

it('金額和送單時不同：記為失敗，訂單不入帳', function () {
    $transaction = pendingPayment();

    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction, ['TradeAmt' => '1']));

    expect($response->getContent())->toBe('1|OK');

    $transaction->refresh();
    expect($transaction->status)->toBe('failed')
        ->and($transaction->order->payment_status)->not->toBe('paid');
});

it('模擬付款（SimulatePaid=1）：回 1|OK，但不入帳也不記成已收到', function () {
    $transaction = pendingPayment();

    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction, ['SimulatePaid' => '1']));

    expect($response->getContent())->toBe('1|OK');

    $transaction->refresh();
    expect($transaction->status)->toBe('pending')
        ->and($transaction->received_at)->toBeNull()
        ->and($transaction->trade_no)->toBeNull()
        ->and($transaction->order->payment_status)->toBe('unpaid');
});

it('同一筆通知再送一次：仍回 1|OK', function () {
    $transaction = pendingPayment();
    $payload = signedNotification($transaction);

    $this->post(PaymentController::NOTIFY_PATH, $payload)->assertOk();
    $response = $this->post(PaymentController::NOTIFY_PATH, $payload);

    $response->assertOk();
    expect($response->getContent())->toBe('1|OK');
});

it('已收過通知後，再來的不同結果不會蓋掉第一次的紀錄', function () {
    $transaction = pendingPayment();
    $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction))->assertOk();
    $firstReceivedAt = $transaction->refresh()->received_at;

    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($transaction, ['RtnCode' => '10100248']));

    expect($response->getContent())->toBe('1|OK');

    $transaction->refresh();
    expect($transaction->status)->toBe('paid')
        ->and($transaction->received_at->equalTo($firstReceivedAt))->toBeTrue()
        ->and($transaction->order->payment_status)->toBe('paid');
});

it('訂單已由另一次付款入帳，再收到第二次付款成功：金流紀錄照記，訂單維持已付款', function () {
    $first = pendingPayment('MO2612141200001234', '01');
    $second = pendingPayment('MO2612141200001234', '02');

    $this->post(PaymentController::NOTIFY_PATH, signedNotification($first, ['TradeNo' => '2612141530000001']))->assertOk();
    $response = $this->post(PaymentController::NOTIFY_PATH, signedNotification($second, ['TradeNo' => '2612141530000002']));

    expect($response->getContent())->toBe('1|OK')
        ->and($second->refresh()->status)->toBe('paid')
        ->and($second->order->payment_status)->toBe('paid');
});

it('第一次付款失敗後重新付款成功：訂單改成已付款', function () {
    $first = pendingPayment('MO2612141200001234', '01');
    $second = pendingPayment('MO2612141200001234', '02');

    $this->post(PaymentController::NOTIFY_PATH, signedNotification($first, ['RtnCode' => '10100248', 'TradeNo' => '2612141530000001']))->assertOk();
    expect($first->refresh()->order->payment_status)->toBe('failed');

    $this->post(PaymentController::NOTIFY_PATH, signedNotification($second, ['TradeNo' => '2612141530000002']))->assertOk();

    expect($second->refresh()->order->payment_status)->toBe('paid');
});
