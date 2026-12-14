<?php

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Policies\OrderPolicy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->owner = User::factory()->withRole(Role::OWNER)->create();

    Order::factory()->channel('website')->status('pending')->create(['order_no' => 'WEB-PENDING']);
    Order::factory()->channel('website')->status('shipped')->create(['order_no' => 'WEB-SHIPPED']);
    Order::factory()->channel('shopee')->status('pending')->create(['order_no' => 'SHP-PENDING']);
    Order::factory()->channel('momo')->status('cancelled')->create(['order_no' => 'MOMO-CANCEL']);
});

/** @return list<string> 列表上出現的訂單編號 */
function listedOrderNos(string $html): array
{
    preg_match_all('/data-order-no="([^"]+)"/', $html, $matches);

    return collect($matches[1])->sort()->values()->all();
}

test('沒有篩選時三個通路的訂單都在同一個列表', function () {
    $html = $this->actingAs($this->owner)->get(route('admin.orders'))->assertOk()->getContent();

    expect(listedOrderNos($html))->toBe(['MOMO-CANCEL', 'SHP-PENDING', 'WEB-PENDING', 'WEB-SHIPPED']);
});

test('依通路篩選', function (string $channel, array $expected) {
    $html = $this->actingAs($this->owner)->get(route('admin.orders', ['channel' => $channel]))->assertOk()->getContent();

    expect(listedOrderNos($html))->toBe($expected);
})->with([
    '官網' => ['website', ['WEB-PENDING', 'WEB-SHIPPED']],
    '蝦皮' => ['shopee', ['SHP-PENDING']],
    'momo' => ['momo', ['MOMO-CANCEL']],
]);

test('依訂單狀態篩選', function () {
    $html = $this->actingAs($this->owner)->get(route('admin.orders', ['status' => 'pending']))->assertOk()->getContent();

    expect(listedOrderNos($html))->toBe(['SHP-PENDING', 'WEB-PENDING']);
});

test('通路與狀態可以同時篩選', function () {
    $html = $this->actingAs($this->owner)
        ->get(route('admin.orders', ['channel' => 'website', 'status' => 'pending']))
        ->assertOk()->getContent();

    expect(listedOrderNos($html))->toBe(['WEB-PENDING']);
});

test('不認得的篩選值當作沒篩選，不會出錯', function (array $query) {
    $html = $this->actingAs($this->owner)->get(route('admin.orders', $query))->assertOk()->getContent();

    expect(listedOrderNos($html))->toHaveCount(4);
})->with([
    '不存在的通路' => [['channel' => 'amazon']],
    '空字串' => [['channel' => '', 'status' => '']],
    '陣列' => [['channel' => ['website'], 'status' => ['pending']]],
]);

test('分頁連結保留篩選條件', function () {
    Order::factory()->count(25)->channel('shopee')->create();

    $this->actingAs($this->owner)
        ->get(route('admin.orders', ['channel' => 'shopee']))
        ->assertOk()
        ->assertSee('channel=shopee&amp;page=2', false);
});

test('客服與倉管有 orders.view 可以看列表', function (string $role) {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get(route('admin.orders'))->assertOk()->assertSee('WEB-PENDING');
})->with([Role::SUPPORT, Role::WAREHOUSE]);

test('OrderPolicy 依角色權限判斷能不能看訂單列表', function () {
    $policy = new OrderPolicy;

    expect($policy->viewAny($this->owner))->toBeTrue()
        ->and($policy->viewAny(User::factory()->create()))->toBeFalse();
});
