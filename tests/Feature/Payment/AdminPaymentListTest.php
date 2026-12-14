<?php

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->owner = User::factory()->withRole(Role::OWNER)->create();

    $orderA = Order::factory()->create(['order_no' => 'MO2612140000000001', 'channel' => 'website', 'channel_order_no' => null]);
    $orderB = Order::factory()->create(['order_no' => 'MO2612140000000002', 'channel' => 'website', 'channel_order_no' => null]);

    PaymentTransaction::create([
        'order_id' => $orderA->id, 'merchant_trade_no' => 'MO261214000000000101', 'amount' => 1800, 'status' => 'failed',
        'trade_no' => '2612140000000001', 'received_at' => now(),
        'raw_payload' => ['RtnMsg' => '交易失敗', 'PaymentType' => 'Credit_CreditCard', 'CheckMacValue' => 'SECRETLOOKINGMAC0001'],
    ]);
    PaymentTransaction::create([
        'order_id' => $orderA->id, 'merchant_trade_no' => 'MO261214000000000102', 'amount' => 1800, 'status' => 'paid',
        'trade_no' => '2612140000000002', 'received_at' => now(),
        'raw_payload' => ['RtnMsg' => '交易成功', 'PaymentType' => 'Credit_CreditCard', 'CheckMacValue' => 'SECRETLOOKINGMAC0002'],
    ]);
    PaymentTransaction::create([
        'order_id' => $orderB->id, 'merchant_trade_no' => 'MO261214000000000201', 'amount' => 950, 'status' => 'pending',
    ]);
});

/** @return list<string> 列表上出現的特店交易編號 */
function listedMerchantTradeNos(string $html): array
{
    preg_match_all('/data-merchant-trade-no="([^"]+)"/', $html, $matches);

    return collect($matches[1])->sort()->values()->all();
}

test('金流紀錄頁列出每一筆紀錄，含訂單編號、綠界交易編號與付款方式', function () {
    $this->actingAs($this->owner)
        ->get(route('admin.payments'))
        ->assertOk()
        ->assertSee('MO2612140000000001')
        ->assertSee('2612140000000002')
        ->assertSee('Credit_CreditCard')
        ->assertSee('交易成功')
        ->assertSee('NT$ 950');
});

test('不再是占位頁', function () {
    $this->actingAs($this->owner)->get(route('admin.payments'))->assertOk()->assertSee('data-testid="payment-table"', false);
});

test('原始通知的檢查碼不顯示在畫面上', function () {
    $this->actingAs($this->owner)->get(route('admin.payments'))->assertOk()->assertDontSee('SECRETLOOKINGMAC');
});

test('依狀態篩選', function (string $status, array $expected) {
    $html = $this->actingAs($this->owner)->get(route('admin.payments', ['status' => $status]))->assertOk()->getContent();

    expect(listedMerchantTradeNos($html))->toBe($expected);
})->with([
    '等待付款' => ['pending', ['MO261214000000000201']],
    '付款成功' => ['paid', ['MO261214000000000102']],
    '付款失敗' => ['failed', ['MO261214000000000101']],
]);

test('依訂單編號查詢，前後空白不影響', function () {
    $html = $this->actingAs($this->owner)
        ->get(route('admin.payments', ['order_no' => ' MO2612140000000001 ']))
        ->assertOk()->getContent();

    expect(listedMerchantTradeNos($html))->toBe(['MO261214000000000101', 'MO261214000000000102']);
});

test('不認得的篩選值當作沒篩選，不會出錯', function (array $query) {
    $html = $this->actingAs($this->owner)->get(route('admin.payments', $query))->assertOk()->getContent();

    expect(listedMerchantTradeNos($html))->toHaveCount(3);
})->with([
    '不存在的狀態' => [['status' => 'refunded']],
    '空字串' => [['status' => '', 'order_no' => '']],
    '陣列' => [['status' => ['paid'], 'order_no' => ['MO2612140000000001']]],
]);

test('分頁連結保留篩選條件', function () {
    $order = Order::factory()->create();
    foreach (range(1, 25) as $i) {
        PaymentTransaction::create([
            'order_id' => $order->id, 'merchant_trade_no' => sprintf('PAGE%016d', $i), 'amount' => 100, 'status' => 'pending',
        ]);
    }

    $this->actingAs($this->owner)
        ->get(route('admin.payments', ['status' => 'pending']))
        ->assertOk()
        ->assertSee('status=pending&amp;page=2', false);
});

test('客服有 payments.view 可以看', function () {
    $this->actingAs(User::factory()->withRole(Role::SUPPORT)->create())
        ->get(route('admin.payments'))
        ->assertOk()
        ->assertSee('MO261214000000000201');
});

test('沒有 payments.view 的角色被擋', function () {
    $this->actingAs(User::factory()->withRole(Role::WAREHOUSE)->create())
        ->get(route('admin.payments'))
        ->assertForbidden();
});

test('未登入導向登入頁', function () {
    $this->get(route('admin.payments'))->assertRedirect(route('login'));
});
