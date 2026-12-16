<?php

use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->owner = User::factory()->withRole(Role::OWNER)->create();
});

/** 建一張指定通路、狀態、付款狀態、金額、下單時間（UTC）的訂單。 */
function reportOrder(string $channel, string $createdAtUtc, int $total = 1000, string $status = 'pending', string $paymentStatus = 'unpaid'): Order
{
    return Order::factory()->channel($channel)->status($status)->create([
        'payment_status' => $paymentStatus,
        'total' => $total,
        'created_at' => CarbonImmutable::parse($createdAtUtc, 'UTC'),
    ]);
}

/** 報表表格某一列某一欄的數字（去掉 NT$ 與千分位）。 */
function reportCell(string $html, string $channel, string $column): int
{
    $pattern = '/data-report-channel="'.preg_quote($channel, '/').'".*?data-col="'.preg_quote($column, '/').'">(.*?)<\/td>/s';

    expect(preg_match($pattern, $html, $matches))->toBe(1, "找不到 {$channel} 的 {$column}");

    return (int) preg_replace('/\D/', '', strip_tags($matches[1]));
}

/** 訂單列表頁「共 N 筆」的 N。 */
function reportListedOrderTotal(string $html): int
{
    expect(preg_match('/data-testid="order-count">共 (\d+) 筆/', $html, $matches))->toBe(1);

    return (int) $matches[1];
}

/** 報表某一格連結的網址。 */
function reportCellLink(string $html, string $channel, string $column): string
{
    $pattern = '/data-report-channel="'.preg_quote($channel, '/').'".*?data-col="'.preg_quote($column, '/').'">\s*<a href="([^"]+)"/s';

    expect(preg_match($pattern, $html, $matches))->toBe(1, "{$channel} 的 {$column} 沒有連結");

    return html_entity_decode($matches[1]);
}

test('依通路列出訂單數與銷售額：已取消不算、銷售額只加已付款', function () {
    $day = '2026-12-10 04:00:00';

    reportOrder('website', $day, 1200, 'processing', 'paid');
    reportOrder('website', $day, 800, 'pending', 'unpaid');
    reportOrder('website', $day, 500, 'pending', 'failed');
    reportOrder('website', $day, 9999, 'cancelled', 'paid');
    reportOrder('shopee', $day, 300, 'completed', 'paid');
    reportOrder('shopee', $day, 450, 'shipped', 'paid');

    $html = $this->actingAs($this->owner)
        ->get(route('admin.reports', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()->getContent();

    expect(reportCell($html, 'website', 'orders'))->toBe(3)
        ->and(reportCell($html, 'website', 'sales'))->toBe(1200)
        ->and(reportCell($html, 'website', 'paid_orders'))->toBe(1)
        ->and(reportCell($html, 'website', 'cancelled'))->toBe(1)
        ->and(reportCell($html, 'website', 'all_orders'))->toBe(4)
        ->and(reportCell($html, 'shopee', 'orders'))->toBe(2)
        ->and(reportCell($html, 'shopee', 'sales'))->toBe(750)
        ->and(reportCell($html, 'momo', 'orders'))->toBe(0)
        ->and(reportCell($html, 'momo', 'sales'))->toBe(0)
        ->and(reportCell($html, 'total', 'orders'))->toBe(5)
        ->and(reportCell($html, 'total', 'sales'))->toBe(1950)
        ->and(reportCell($html, 'total', 'all_orders'))->toBe(6);
});

test('期間依台北時間切日：台北午夜前算當天、午夜後算隔天', function () {
    // 台北 12/14 00:00 = UTC 12/13 16:00；台北 12/15 00:00 = UTC 12/14 16:00
    reportOrder('website', '2026-12-13 15:59:59', 100, 'pending', 'paid'); // 台北 12/13 23:59:59，期間外
    reportOrder('website', '2026-12-13 16:00:00', 200, 'pending', 'paid'); // 台北 12/14 00:00:00，期間內
    reportOrder('website', '2026-12-14 15:59:59', 400, 'pending', 'paid'); // 台北 12/14 23:59:59，期間內
    reportOrder('website', '2026-12-14 16:00:00', 800, 'pending', 'paid'); // 台北 12/15 00:00:00，期間外

    $html = $this->actingAs($this->owner)
        ->get(route('admin.reports', ['from' => '2026-12-14', 'to' => '2026-12-14']))
        ->assertOk()->getContent();

    expect(reportCell($html, 'website', 'orders'))->toBe(2)
        ->and(reportCell($html, 'website', 'sales'))->toBe(600);
});

test('沒帶期間時看本月 1 日到今天（台北時間）', function () {
    // UTC 11/30 17:00 已經是台北 12/1 01:00，所以「本月」是 12 月
    $this->travelTo(CarbonImmutable::parse('2026-11-30 17:00:00', 'UTC'));

    reportOrder('momo', '2026-11-30 16:30:00', 700, 'pending', 'paid'); // 台北 12/1 00:30
    reportOrder('momo', '2026-11-30 15:30:00', 900, 'pending', 'paid'); // 台北 11/30 23:30

    $html = $this->actingAs($this->owner)->get(route('admin.reports'))->assertOk()->getContent();

    expect($html)->toContain('期間：2026-12-01 至 2026-12-01')
        ->and(reportCell($html, 'momo', 'orders'))->toBe(1)
        ->and(reportCell($html, 'momo', 'sales'))->toBe(700);
});

test('期間格式不對時改看本月並提示', function (array $query) {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 04:00:00', 'UTC'));

    $this->actingAs($this->owner)
        ->get(route('admin.reports', $query))
        ->assertOk()
        ->assertSee('期間：2026-12-01 至 2026-12-15')
        ->assertSee('data-testid="report-invalid-period"', false);
})->with([
    '不存在的日期' => [['from' => '2026-02-31', 'to' => '2026-03-01']],
    '不是日期' => [['from' => 'yesterday']],
    '陣列' => [['from' => ['2026-12-01'], 'to' => '2026-12-31']],
]);

test('報表數字點過去的訂單列表，筆數和報表一致', function () {
    $day = '2026-12-10 04:00:00';
    reportOrder('website', $day, 100, 'pending');
    reportOrder('website', $day, 100, 'cancelled');
    reportOrder('shopee', $day, 100, 'shipped', 'paid');
    reportOrder('shopee', '2026-11-30 15:59:59', 100); // 台北 11/30，期間外
    reportOrder('momo', '2026-12-31 16:00:00', 100);   // 台北 2027/1/1，期間外
    reportOrder('momo', '2026-12-31 15:59:59', 100, 'cancelled'); // 台北 12/31 23:59:59，期間內

    $html = $this->actingAs($this->owner)
        ->get(route('admin.reports', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()->getContent();

    foreach (['website', 'shopee', 'momo', 'total'] as $channel) {
        foreach (['all_orders', 'cancelled'] as $column) {
            $listHtml = $this->actingAs($this->owner)->get(reportCellLink($html, $channel, $column))->assertOk()->getContent();

            expect(reportListedOrderTotal($listHtml))->toBe(reportCell($html, $channel, $column), "{$channel} 的 {$column} 對不起來");
        }
    }

    expect(reportCell($html, 'total', 'all_orders'))->toBe(4);
});

test('訂單列表的期間篩選：只填一邊當作只查那一天，格式不對當作沒篩選', function () {
    reportOrder('website', '2026-12-09 20:00:00'); // 台北 12/10 04:00
    reportOrder('website', '2026-12-10 20:00:00'); // 台北 12/11 04:00

    $count = fn (array $query) => reportListedOrderTotal(
        $this->actingAs($this->owner)->get(route('admin.orders', $query))->assertOk()->getContent()
    );

    expect($count(['from' => '2026-12-10']))->toBe(1)
        ->and($count(['to' => '2026-12-11']))->toBe(1)
        ->and($count(['from' => '2026-12-11', 'to' => '2026-12-10']))->toBe(2)
        ->and($count(['from' => 'abc', 'to' => '2026-12-10']))->toBe(2)
        ->and($count([]))->toBe(2);
});

test('ReportPeriod 把台北日期換成 UTC 的查詢範圍', function () {
    $period = ReportPeriod::fromInput('2026-12-01', '2026-12-31');

    expect($period->startsAtUtc()->toDateTimeString())->toBe('2026-11-30 16:00:00')
        ->and($period->endsBeforeUtc()->toDateTimeString())->toBe('2026-12-31 16:00:00')
        ->and(ReportPeriod::fromInput(null, null))->toBeNull()
        ->and(ReportPeriod::fromInput('', ''))->toBeNull()
        ->and(ReportPeriod::fromInput('2026-12-01', '2026-13-01'))->toBeNull();
});

test('有 reports.view 但沒有 orders.view 的角色：看得到數字，但數字不帶連結', function () {
    $role = Role::create(['name' => 'report_viewer', 'label' => '只看報表']);
    $role->permissions()->sync(Permission::where('key', 'reports.view')->pluck('id'));
    $user = User::factory()->withRole('report_viewer')->create();

    reportOrder('website', '2026-12-10 04:00:00', 100, 'cancelled');
    reportOrder('website', '2026-12-10 04:00:00', 100);

    $html = $this->actingAs($user)
        ->get(route('admin.reports', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()->getContent();

    expect(reportCell($html, 'website', 'all_orders'))->toBe(2)
        ->and(reportCell($html, 'website', 'cancelled'))->toBe(1)
        ->and($html)->not->toContain(route('admin.orders'));
});

test('資料裡有不認得的通路代號時照樣列出，合計也算進去', function () {
    reportOrder('website', '2026-12-10 04:00:00', 100, 'pending', 'paid');
    Order::factory()->create([
        'channel' => 'yahoo',
        'payment_status' => 'paid',
        'total' => 300,
        'created_at' => CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'),
    ]);

    $html = $this->actingAs($this->owner)
        ->get(route('admin.reports', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()->getContent();

    expect(reportCell($html, 'yahoo', 'orders'))->toBe(1)
        ->and(reportCell($html, 'yahoo', 'sales'))->toBe(300)
        ->and(reportCell($html, 'total', 'orders'))->toBe(2)
        ->and(reportCell($html, 'total', 'sales'))->toBe(400);
});

test('報表頁的期間：只填一邊當作只看那一天，起日晚於迄日時對調，不顯示格式錯誤提示', function (array $query, string $shown, int $orders) {
    reportOrder('website', '2026-12-09 20:00:00'); // 台北 12/10 04:00
    reportOrder('website', '2026-12-10 20:00:00'); // 台北 12/11 04:00

    $html = $this->actingAs($this->owner)
        ->get(route('admin.reports', $query))
        ->assertOk()
        ->assertSee($shown)
        ->assertDontSee('data-testid="report-invalid-period"', false)
        ->getContent();

    expect(reportCell($html, 'website', 'orders'))->toBe($orders);
})->with([
    '只填起日' => [['from' => '2026-12-10'], '期間：2026-12-10 至 2026-12-10', 1],
    '只填迄日' => [['to' => '2026-12-11'], '期間：2026-12-11 至 2026-12-11', 1],
    '起迄顛倒' => [['from' => '2026-12-11', 'to' => '2026-12-10'], '期間：2026-12-10 至 2026-12-11', 2],
]);

test('合計列每一欄都等於各通路加總', function () {
    $day = '2026-12-10 04:00:00';
    reportOrder('website', $day, 1200, 'processing', 'paid');
    reportOrder('website', $day, 500, 'cancelled', 'paid');
    reportOrder('shopee', $day, 300, 'completed', 'paid');
    reportOrder('shopee', $day, 700, 'cancelled', 'unpaid');
    reportOrder('momo', $day, 450, 'pending', 'unpaid');
    reportOrder('momo', $day, 650, 'shipped', 'paid');

    $html = $this->actingAs($this->owner)
        ->get(route('admin.reports', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()->getContent();

    foreach (['orders', 'sales', 'paid_orders', 'cancelled', 'all_orders'] as $column) {
        $sum = array_sum(array_map(fn ($channel) => reportCell($html, $channel, $column), ['website', 'shopee', 'momo']));

        expect(reportCell($html, 'total', $column))->toBe($sum, "合計的 {$column} 跟各通路加總不同");
    }

    expect(reportCell($html, 'total', 'paid_orders'))->toBe(3)
        ->and(reportCell($html, 'total', 'cancelled'))->toBe(2);
});

test('沒登入打開報表會被導到登入頁', function () {
    $this->get(route('admin.reports'))->assertRedirect(route('login'));
});

test('有 reports.view 的角色才打得開報表', function (string $role) {
    $user = User::factory()->withRole($role)->create();
    $expected = $user->hasPermission('reports.view') ? 200 : 403;

    $this->actingAs($user)->get(route('admin.reports'))->assertStatus($expected);
})->with([Role::OWNER, Role::SUPPORT, Role::WAREHOUSE]);
