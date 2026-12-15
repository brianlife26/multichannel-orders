<?php

use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * MS7-T4：後台通知紀錄頁。老闆、客服看得到，倉管不行；可依事件、管道、狀態、訂單編號篩選。
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $orderA = Order::factory()->create(['order_no' => 'MO2612150000000501', 'channel' => 'website', 'channel_order_no' => null]);
    $orderB = Order::factory()->create(['order_no' => 'MO2612150000000502', 'channel' => 'website', 'channel_order_no' => null]);

    $this->sentMail = NotificationLog::create([
        'order_id' => $orderA->id, 'channel' => 'mail', 'recipient' => 'a@example.com',
        'event' => 'payment_completed', 'status' => 'sent', 'sent_at' => now(),
    ]);
    $this->failedLine = NotificationLog::create([
        'order_id' => $orderA->id, 'channel' => 'line', 'recipient' => 'U0123',
        'event' => 'payment_completed', 'status' => 'failed', 'error' => 'LINE 推播失敗（HTTP 500）：<script>x</script>',
    ]);
    $this->shippedMail = NotificationLog::create([
        'order_id' => $orderB->id, 'channel' => 'mail', 'recipient' => null,
        'event' => 'shipped', 'status' => 'failed', 'error' => '沒有收件人',
    ]);
});

/** @return list<int> 列表上出現的紀錄 id */
function listedNotificationLogIds(string $html): array
{
    preg_match_all('/data-log-id="(\d+)"/', $html, $matches);

    return array_map('intval', $matches[1]);
}

test('老闆、客服看得到通知紀錄頁，所有紀錄都列出，失敗原因有跳脫', function (string $role) {
    $user = User::factory()->withRole($role)->create();

    $response = $this->actingAs($user)->get(route('admin.notifications'))
        ->assertOk()
        ->assertSee('通知紀錄')
        ->assertSee('共 3 筆')
        ->assertSee('付款完成')
        ->assertSee('已出貨')
        ->assertSee('送出失敗')
        ->assertSee('沒有收件人')
        ->assertDontSee('<script>x</script>', false);

    expect(listedNotificationLogIds($response->getContent()))
        ->toEqualCanonicalizing([$this->sentMail->id, $this->failedLine->id, $this->shippedMail->id]);
})->with([Role::OWNER, Role::SUPPORT]);

test('倉管沒有 notifications.view，回 403', function () {
    $user = User::factory()->withRole(Role::WAREHOUSE)->create();

    $this->actingAs($user)->get(route('admin.notifications'))->assertForbidden();
});

test('依事件、管道、狀態、訂單編號篩選', function (array $query, string $expected) {
    $user = User::factory()->withRole(Role::OWNER)->create();

    $html = $this->actingAs($user)->get(route('admin.notifications', $query))->assertOk()->getContent();

    $ids = ['sentMail' => $this->sentMail->id, 'failedLine' => $this->failedLine->id, 'shippedMail' => $this->shippedMail->id];
    $want = array_map(fn ($key) => $ids[$key], explode(',', $expected));

    expect(listedNotificationLogIds($html))->toEqualCanonicalizing($want);
})->with([
    '事件' => [['event' => 'shipped'], 'shippedMail'],
    '管道' => [['channel' => 'line'], 'failedLine'],
    '狀態' => [['status' => 'sent'], 'sentMail'],
    '訂單編號' => [['order_no' => ' MO2612150000000501 '], 'sentMail,failedLine'],
    '組合' => [['channel' => 'mail', 'status' => 'failed'], 'shippedMail'],
    '不認得的值當沒篩' => [['event' => 'refunded', 'channel' => 'fax'], 'sentMail,failedLine,shippedMail'],
]);
