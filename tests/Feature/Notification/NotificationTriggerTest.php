<?php

use App\Http\Controllers\Storefront\PaymentController;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Payment\CheckMacValue;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
 * MS7-T4：付款完成、出貨（推進到配送中）時送 Email 與 LINE，每個管道一筆通知紀錄。
 * 重複的綠界通知、付款失敗、其他物流狀態都不送。
 */

uses(RefreshDatabase::class);

const TRIGGER_HASH_KEY = 'pwFHCqoQZGmho4w6';
const TRIGGER_HASH_IV = 'EkRm7iFT261dpevs';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    Http::preventStrayRequests();
    Mail::fake();
    // Http::fake 先登記的規則先生效，所以 LINE 的回應由各測試自己決定，不放在這裡。

    config([
        'services.ecpay' => [
            'merchant_id' => '3002607',
            'hash_key' => TRIGGER_HASH_KEY,
            'hash_iv' => TRIGGER_HASH_IV,
            'checkout_url' => 'https://payment-stage.ecpay.com.tw/Cashier/AioCheckOut/V5',
        ],
        'services.line.channel_access_token' => 'test-line-token',
        'services.line.notify_to' => 'U0123456789abcdef0123456789abcdef',
        'services.line.push_url' => 'https://api.line.me/v2/bot/message/push',
    ]);

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612150000000401', 'channel' => 'website', 'channel_order_no' => null,
        'payment_status' => 'unpaid', 'shipping_status' => 'pending', 'total' => 1500,
        'recipient_name' => '王小明', 'recipient_email' => 'buyer@example.com',
    ]);
    $this->transaction = PaymentTransaction::create([
        'order_id' => $this->order->id, 'merchant_trade_no' => 'MO261215000000040101', 'amount' => 1500, 'status' => 'pending',
    ]);
});

function triggerNotification(array $overrides = []): array
{
    $payload = array_merge([
        'MerchantID' => '3002607',
        'MerchantTradeNo' => 'MO261215000000040101',
        'StoreID' => '',
        'RtnCode' => '1',
        'RtnMsg' => '交易成功',
        'TradeNo' => '2612150000040101',
        'TradeAmt' => '1500',
        'PaymentDate' => '2026/12/15 10:00:30',
        'PaymentType' => 'Credit_CreditCard',
        'PaymentTypeChargeFee' => '30',
        'TradeDate' => '2026/12/15 09:59:02',
        'SimulatePaid' => '0',
        'CustomField1' => '',
        'CustomField2' => '',
        'CustomField3' => '',
        'CustomField4' => '',
    ], $overrides);
    $payload['CheckMacValue'] = (new CheckMacValue(TRIGGER_HASH_KEY, TRIGGER_HASH_IV))->generate($payload);

    return $payload;
}

/** @return list<array{event: string, channel: string, status: string}> */
function triggerLogs(): array
{
    return NotificationLog::orderBy('id')->get(['event', 'channel', 'status'])->map->only(['event', 'channel', 'status'])->all();
}

test('付款完成：Email 與 LINE 各送一次，各一筆紀錄', function () {
    Http::fake(['api.line.me/*' => Http::response([], 200)]);
    $this->post(PaymentController::NOTIFY_PATH, triggerNotification())->assertOk()->assertSee('1|OK');

    expect($this->order->fresh()->payment_status)->toBe('paid')
        ->and(triggerLogs())->toBe([
            ['event' => 'payment_completed', 'channel' => 'mail', 'status' => 'sent'],
            ['event' => 'payment_completed', 'channel' => 'line', 'status' => 'sent'],
        ]);
    Mail::assertSentCount(1);
    Http::assertSentCount(1);
});

test('同一筆付款通知送兩次，只通知一次', function () {
    Http::fake(['api.line.me/*' => Http::response([], 200)]);
    $this->post(PaymentController::NOTIFY_PATH, triggerNotification())->assertSee('1|OK');
    $this->post(PaymentController::NOTIFY_PATH, triggerNotification())->assertSee('1|OK');

    expect(NotificationLog::count())->toBe(2);
    Mail::assertSentCount(1);
    Http::assertSentCount(1);
});

test('付款失敗不通知', function () {
    $this->post(PaymentController::NOTIFY_PATH, triggerNotification(['RtnCode' => '10100248', 'RtnMsg' => '拒絕交易']))->assertSee('1|OK');

    expect($this->order->fresh()->payment_status)->toBe('failed')
        ->and(NotificationLog::count())->toBe(0);
});

test('訂單已付款又收到另一筆付款成功通知，不再通知', function () {
    $this->order->update(['payment_status' => 'paid']);

    $this->post(PaymentController::NOTIFY_PATH, triggerNotification())->assertSee('1|OK');

    expect(NotificationLog::count())->toBe(0);
});

test('通知送不出去，付款仍入帳並回 1|OK', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'server error'], 500)]);

    $this->post(PaymentController::NOTIFY_PATH, triggerNotification())->assertOk()->assertSee('1|OK');

    expect($this->order->fresh()->payment_status)->toBe('paid')
        ->and(NotificationLog::orderBy('id')->pluck('status', 'channel')->all())->toBe(['mail' => 'sent', 'line' => 'failed']);
});

test('出貨：推進到配送中時送一次；之後的已到店、已取貨不送', function () {
    Http::fake(['api.line.me/*' => Http::response([], 200)]);
    $warehouse = User::factory()->withRole(Role::WAREHOUSE)->create();
    $shipment = Shipment::create([
        'order_id' => $this->order->id, 'logistics_type' => 'FAMI', 'store_id' => '006598',
        'store_name' => '測試門市', 'logistics_no' => '2948123', 'status' => 'created',
    ]);

    foreach (['created', 'in_transit', 'arrived'] as $from) {
        $this->actingAs($warehouse)
            ->post(route('admin.shipments.advance-status', $shipment), ['from' => $from])
            ->assertRedirect(route('admin.shipments'));
    }

    expect($shipment->fresh()->status)->toBe('picked_up')
        ->and(triggerLogs())->toBe([
            ['event' => 'shipped', 'channel' => 'mail', 'status' => 'sent'],
            ['event' => 'shipped', 'channel' => 'line', 'status' => 'sent'],
        ]);
});

test('出貨推進失敗（畫面資料是舊的）不送通知', function () {
    $warehouse = User::factory()->withRole(Role::WAREHOUSE)->create();
    $shipment = Shipment::create([
        'order_id' => $this->order->id, 'logistics_type' => 'FAMI', 'store_id' => '006598',
        'store_name' => '測試門市', 'logistics_no' => '2948123', 'status' => 'in_transit',
    ]);

    $this->actingAs($warehouse)->post(route('admin.shipments.advance-status', $shipment), ['from' => 'created']);

    expect(NotificationLog::count())->toBe(0);
});
