<?php

use App\Models\Order;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    // 推進狀態只改本機資料，任何對外請求都算錯。
    Http::preventStrayRequests();

    $this->warehouse = User::factory()->withRole(Role::WAREHOUSE)->create();

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612150000000002', 'channel' => 'website', 'channel_order_no' => null,
        'shipping_status' => 'pending', 'total' => 280,
    ]);
    $this->shipment = Shipment::create([
        'order_id' => $this->order->id, 'logistics_type' => 'FAMI', 'store_id' => '006598',
        'store_name' => '測試門市', 'logistics_no' => '2948123', 'status' => 'created',
    ]);
});

function advanceShipmentAs(User $user, Shipment $shipment, string $from)
{
    return test()->actingAs($user)->post(route('admin.shipments.advance-status', $shipment), ['from' => $from]);
}

test('測試用按鈕依序推進：已建立物流單 → 配送中 → 已到店 → 已取貨，訂單出貨狀態同步', function () {
    $steps = [
        ['created', 'in_transit', '配送中', 'shipped'],
        ['in_transit', 'arrived', '已到店', 'shipped'],
        ['arrived', 'picked_up', '已取貨', 'delivered'],
    ];

    foreach ($steps as [$from, $to, $label, $shippingStatus]) {
        advanceShipmentAs($this->warehouse, $this->shipment, $from)
            ->assertRedirect(route('admin.shipments'))
            ->assertSessionHas('shipment_status', "MO2612150000000002 物流狀態已改為「{$label}」（測試用，未通知綠界）。");

        expect($this->shipment->fresh()->status)->toBe($to)
            ->and($this->order->fresh()->shipping_status)->toBe($shippingStatus);
    }
});

test('已取貨後不能再推進', function () {
    $this->shipment->update(['status' => 'picked_up']);

    advanceShipmentAs($this->warehouse, $this->shipment, 'picked_up')
        ->assertSessionHas('shipment_error', 'MO2612150000000002：物流狀態已經是「已取貨」，沒有下一步了。');

    expect($this->shipment->fresh()->status)->toBe('picked_up');
});

test('還沒建物流單不能推進', function () {
    $this->shipment->update(['logistics_no' => null, 'status' => 'store_selected']);

    advanceShipmentAs($this->warehouse, $this->shipment, 'store_selected')
        ->assertSessionHas('shipment_error', 'MO2612150000000002：還沒建立物流單，不能推進物流狀態。');

    expect($this->shipment->fresh()->status)->toBe('store_selected')
        ->and($this->order->fresh()->shipping_status)->toBe('pending');
});

test('畫面上的狀態是舊的（連按兩次）時只推進一步', function () {
    advanceShipmentAs($this->warehouse, $this->shipment, 'created')->assertSessionHas('shipment_status');
    // 第二次送出仍帶舊的 from=created。
    advanceShipmentAs($this->warehouse, $this->shipment, 'created')
        ->assertSessionHas('shipment_error', 'MO2612150000000002：物流狀態已經是「配送中」，畫面上的資料是舊的，請重新整理後再按。');

    expect($this->shipment->fresh()->status)->toBe('in_transit');
});

test('from 缺少或不是合法狀態時擋下', function (?string $from) {
    $this->actingAs($this->warehouse)
        ->post(route('admin.shipments.advance-status', $this->shipment), $from === null ? [] : ['from' => $from])
        ->assertSessionHasErrors('from');

    expect($this->shipment->fresh()->status)->toBe('created');
})->with([null, 'delivered', '']);

test('沒有物流權限的客服不能推進狀態', function () {
    $support = User::factory()->withRole(Role::SUPPORT)->create();

    advanceShipmentAs($support, $this->shipment, 'created')->assertForbidden();

    expect($this->shipment->fresh()->status)->toBe('created');
});

test('推進狀態不呼叫綠界', function () {
    Http::fake();

    advanceShipmentAs($this->warehouse, $this->shipment, 'created');

    Http::assertNothingSent();
});

test('物流頁的推進按鈕標明測試用，已取貨後不再顯示', function () {
    $this->actingAs($this->warehouse)->get(route('admin.shipments'))
        ->assertOk()
        ->assertSee('【測試用】改為「配送中」')
        ->assertSee('建單後的狀態用標明「測試用」的按鈕推進');

    $this->shipment->update(['status' => 'arrived']);
    $this->actingAs($this->warehouse)->get(route('admin.shipments'))
        ->assertSee('已到店')
        ->assertSee('【測試用】改為「已取貨」');

    $this->shipment->update(['status' => 'picked_up']);
    $this->actingAs($this->warehouse)->get(route('admin.shipments'))
        ->assertSee('已取貨')
        ->assertDontSee('【測試用】改為');
});

test('還沒建物流單的列只有建單按鈕，沒有測試用推進按鈕', function () {
    $this->shipment->update(['logistics_no' => null, 'status' => 'store_selected']);

    $this->actingAs($this->warehouse)->get(route('admin.shipments'))
        ->assertSee('建立物流單（綠界測試環境）')
        ->assertDontSee('【測試用】改為');
});
