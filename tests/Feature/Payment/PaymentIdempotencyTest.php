<?php

use App\Http\Controllers\Storefront\PaymentController;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Payment\CheckMacValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

/*
 * 故事 2：綠界沒收到 1|OK 會在當天重送同一筆付款通知。
 * 同一筆帶正確檢查碼的通知送兩次，只能入帳一次：兩次都回 1|OK，第二次不改任何資料。
 * 驗收指令：php artisan test --filter=PaymentIdempotency
 */

uses(RefreshDatabase::class);

const IDEMPOTENCY_HASH_KEY = 'pwFHCqoQZGmho4w6';
const IDEMPOTENCY_HASH_IV = 'EkRm7iFT261dpevs';

beforeEach(function () {
    // 綠界文件公開的測試特店帳號。
    config()->set('services.ecpay', [
        'merchant_id' => '3002607',
        'hash_key' => IDEMPOTENCY_HASH_KEY,
        'hash_iv' => IDEMPOTENCY_HASH_IV,
        'checkout_url' => 'https://payment-stage.ecpay.com.tw/Cashier/AioCheckOut/V5',
    ]);

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612141600009999',
        'channel' => 'website',
        'channel_order_no' => null,
        'payment_status' => 'unpaid',
        'total' => 2400,
    ]);

    $this->transaction = PaymentTransaction::create([
        'order_id' => $this->order->id,
        'merchant_trade_no' => 'MO261214160000999901',
        'amount' => 2400,
        'status' => 'pending',
    ]);

    $payload = [
        'MerchantID' => '3002607',
        'MerchantTradeNo' => 'MO261214160000999901',
        'StoreID' => '',
        'RtnCode' => '1',
        'RtnMsg' => '交易成功',
        'TradeNo' => '2612141600099999',
        'TradeAmt' => '2400',
        'PaymentDate' => '2026/12/14 16:00:30',
        'PaymentType' => 'Credit_CreditCard',
        'PaymentTypeChargeFee' => '48',
        'TradeDate' => '2026/12/14 15:59:02',
        'SimulatePaid' => '0',
        'CustomField1' => '',
        'CustomField2' => '',
        'CustomField3' => '',
        'CustomField4' => '',
    ];
    $payload['CheckMacValue'] = (new CheckMacValue(IDEMPOTENCY_HASH_KEY, IDEMPOTENCY_HASH_IV))->generate($payload);

    $this->notification = $payload;
});

/** 金流紀錄與訂單目前存在資料庫裡的樣子，用來比對第二次通知前後有沒有被改。 */
function idempotencySnapshot(Order $order, PaymentTransaction $transaction): array
{
    return [
        'transaction' => $transaction->fresh()->getAttributes(),
        'order' => $order->fresh()->getAttributes(),
    ];
}

test('同一筆帶正確檢查碼的通知送兩次，只入帳一次', function () {
    Log::spy();

    $first = $this->post(PaymentController::NOTIFY_PATH, $this->notification);

    expect($first->getStatusCode())->toBe(200)
        ->and($first->getContent())->toBe('1|OK')
        ->and($this->transaction->fresh()->status)->toBe('paid')
        ->and($this->order->fresh()->payment_status)->toBe('paid');

    $afterFirst = idempotencySnapshot($this->order, $this->transaction);

    // 綠界重送是幾分鐘後的事；推進時間，第二次若有寫入，received_at、updated_at 一定會變。
    $this->travel(5)->minutes();

    $second = $this->post(PaymentController::NOTIFY_PATH, $this->notification);

    expect($second->getStatusCode())->toBe(200)
        ->and($second->getContent())->toBe('1|OK')
        ->and(idempotencySnapshot($this->order, $this->transaction))->toBe($afterFirst)
        ->and(PaymentTransaction::where('trade_no', '2612141600099999')->count())->toBe(1)
        ->and(PaymentTransaction::where('order_id', $this->order->id)->where('status', 'paid')->count())->toBe(1)
        ->and(PaymentTransaction::count())->toBe(1);

    // 第二次若被當成另一筆付款處理，會寫「訂單已付款，又收到另一筆付款成功通知」要人工退款。
    Log::shouldNotHaveReceived('warning');
});

test('第一次付款失敗的通知重送，第二次也不改資料', function () {
    $failed = $this->notification;
    $failed['RtnCode'] = '10100058';
    $failed['RtnMsg'] = '付款失敗';
    unset($failed['CheckMacValue']);
    $failed['CheckMacValue'] = (new CheckMacValue(IDEMPOTENCY_HASH_KEY, IDEMPOTENCY_HASH_IV))->generate($failed);

    $this->post(PaymentController::NOTIFY_PATH, $failed)->assertOk();
    $afterFirst = idempotencySnapshot($this->order, $this->transaction);

    $this->travel(5)->minutes();

    $second = $this->post(PaymentController::NOTIFY_PATH, $failed);

    expect($second->getContent())->toBe('1|OK')
        ->and(idempotencySnapshot($this->order, $this->transaction))->toBe($afterFirst)
        ->and($this->transaction->fresh()->status)->toBe('failed')
        ->and($this->order->fresh()->payment_status)->toBe('failed');
});
