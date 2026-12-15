<?php

use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Inventory\InventoryService;
use App\Services\Notifications\Notifier;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 * MS7-T5：低庫存提醒。扣庫存後跨過門檻（含等於門檻）時推一則 LINE 給店家，一個商品一則；
 * 紀錄記商品和讓庫存跌破門檻的那張訂單。後台每一頁頂端有低庫存橫幅。
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const LOW_STOCK_NOTIFY_TO = 'U0123456789abcdef0123456789abcdef';

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['api.line.me/*' => Http::response([], 200)]);

    config([
        'services.line.channel_access_token' => 'test-line-token',
        'services.line.notify_to' => LOW_STOCK_NOTIFY_TO,
        'services.line.push_url' => 'https://api.line.me/v2/bot/message/push',
    ]);
});

/**
 * 建一張訂單，品項是 [商品, 數量] 的清單。
 *
 * @param  list<array{0: Product, 1: int}>  $lines
 */
function lowStockOrderWith(array $lines, string $orderNo = 'MO2612150000000701'): Order
{
    $order = Order::factory()->create(['order_no' => $orderNo, 'channel' => 'website', 'channel_order_no' => null]);

    foreach ($lines as [$product, $quantity]) {
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity]);
    }

    return $order;
}

test('扣庫存後跌破門檻：推一則 LINE 給店家，紀錄有商品與觸發訂單', function () {
    $product = Product::factory()->stock(8)->create(['sku' => 'BAG-001', 'name' => '帆布托特包', 'low_stock_threshold' => 5]);
    $order = lowStockOrderWith([[$product, 4]]);

    app(InventoryService::class)->reserve($order);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['to'] === LOW_STOCK_NOTIFY_TO
        && $request['messages'][0]['text'] === "【".config('app.name')."】低庫存\n商品：BAG-001 帆布托特包\n剩餘庫存：4（門檻 5）\n觸發訂單：MO2612150000000701（官網）");

    expect(NotificationLog::sole()->only(['order_id', 'product_id', 'channel', 'recipient', 'event', 'status']))->toBe([
        'order_id' => $order->id, 'product_id' => $product->id, 'channel' => 'line',
        'recipient' => LOW_STOCK_NOTIFY_TO, 'event' => 'low_stock', 'status' => 'sent',
    ]);
});

test('剛好等於門檻也算低庫存', function () {
    $product = Product::factory()->stock(7)->create(['low_stock_threshold' => 5]);

    app(InventoryService::class)->reserve(lowStockOrderWith([[$product, 2]]));

    expect(NotificationLog::where('event', 'low_stock')->count())->toBe(1);
});

test('只在跨過門檻那次送：沒跌破不送，原本就偏低再賣也不重送', function () {
    $product = Product::factory()->stock(10)->create(['low_stock_threshold' => 5]);

    app(InventoryService::class)->reserve(lowStockOrderWith([[$product, 3]], 'MO2612150000000711'));   // 10 → 7
    expect(NotificationLog::count())->toBe(0);

    app(InventoryService::class)->reserve(lowStockOrderWith([[$product, 3]], 'MO2612150000000712'));   // 7 → 4，跨過
    app(InventoryService::class)->reserve(lowStockOrderWith([[$product, 1]], 'MO2612150000000713'));   // 4 → 3，已經偏低

    Http::assertSentCount(1);
    expect(NotificationLog::sole()->order->order_no)->toBe('MO2612150000000712');
});

test('同一張訂單有兩個商品跌破門檻：一個商品一則', function () {
    $a = Product::factory()->stock(6)->create(['low_stock_threshold' => 5]);
    $b = Product::factory()->stock(9)->create(['low_stock_threshold' => 3]);
    $c = Product::factory()->stock(50)->create(['low_stock_threshold' => 5]);

    app(InventoryService::class)->reserve(lowStockOrderWith([[$a, 2], [$b, 6], [$c, 1]]));

    Http::assertSentCount(2);
    expect(NotificationLog::orderBy('product_id')->pluck('product_id')->all())->toBe([$a->id, $b->id]);
});

test('外層交易回滾就不送也不記', function () {
    $product = Product::factory()->stock(6)->create(['low_stock_threshold' => 5]);
    $order = lowStockOrderWith([[$product, 2]]);

    try {
        DB::transaction(function () use ($order) {
            app(InventoryService::class)->reserve($order);

            throw new RuntimeException('後面的步驟失敗');
        });
    } catch (RuntimeException) {
    }

    Http::assertNothingSent();
    expect(NotificationLog::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(6);
});

test('庫存不足整張訂單不扣，也不送低庫存提醒', function () {
    $enough = Product::factory()->stock(6)->create(['low_stock_threshold' => 5]);
    $short = Product::factory()->stock(1)->create(['low_stock_threshold' => 0]);

    expect(fn () => app(InventoryService::class)->reserve(lowStockOrderWith([[$enough, 2], [$short, 5]])))
        ->toThrow(InsufficientStockException::class);

    Http::assertNothingSent();
    expect(NotificationLog::count())->toBe(0);
});

test('沒設定店家 LINE user ID：不呼叫 LINE，記成「沒有收件人」，仍記商品與訂單', function () {
    config(['services.line.notify_to' => null]);
    $product = Product::factory()->stock(6)->create(['low_stock_threshold' => 5]);
    $order = lowStockOrderWith([[$product, 2]]);

    app(InventoryService::class)->reserve($order);

    Http::assertNothingSent();
    expect(NotificationLog::sole()->only(['order_id', 'product_id', 'channel', 'status', 'error']))->toBe([
        'order_id' => $order->id, 'product_id' => $product->id, 'channel' => 'line',
        'status' => 'failed', 'error' => '沒有收件人',
    ]);
});

test('低庫存提醒不寄 Email 給客人', function () {
    Illuminate\Support\Facades\Mail::fake();
    $product = Product::factory()->stock(6)->create(['low_stock_threshold' => 5]);

    app(InventoryService::class)->reserve(lowStockOrderWith([[$product, 2]]));

    Illuminate\Support\Facades\Mail::assertNothingSent();
    expect(NotificationLog::pluck('channel')->all())->toBe(['line']);
});

test('訂單通知 send() 不接受 low_stock 事件', function () {
    $order = lowStockOrderWith([]);

    expect(fn () => app(Notifier::class)->send($order, 'low_stock'))
        ->toThrow(InvalidArgumentException::class);
});

test('後台每一頁頂端有低庫存橫幅，列出門檻以下（含等於）的商品', function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    Product::factory()->stock(2)->create(['sku' => 'LOW-002', 'low_stock_threshold' => 5]);
    Product::factory()->stock(5)->create(['sku' => 'EQ-005', 'low_stock_threshold' => 5]);
    Product::factory()->stock(6)->create(['sku' => 'OK-006', 'low_stock_threshold' => 5]);

    foreach ([[Role::OWNER, 'admin.dashboard'], [Role::SUPPORT, 'admin.notifications'], [Role::WAREHOUSE, 'admin.shipments']] as [$role, $route]) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->get(route($route))
            ->assertOk()
            ->assertSee('data-testid="low-stock-banner"', false)
            ->assertSee('2 項商品在門檻以下')
            ->assertSee('LOW-002')
            ->assertSee('EQ-005')
            ->assertDontSee('OK-006');
    }
});

test('沒有低庫存商品時不顯示橫幅', function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    Product::factory()->stock(50)->create(['low_stock_threshold' => 5]);

    $this->actingAs(User::factory()->withRole(Role::OWNER)->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('data-testid="low-stock-banner"', false);
});

test('通知紀錄頁列出低庫存提醒的商品 SKU，可依「低庫存」事件篩選', function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    $product = Product::factory()->stock(6)->create(['sku' => 'CUP-777', 'low_stock_threshold' => 5]);
    app(InventoryService::class)->reserve(lowStockOrderWith([[$product, 2]]));

    $this->actingAs(User::factory()->withRole(Role::OWNER)->create())
        ->get(route('admin.notifications', ['event' => 'low_stock']))
        ->assertOk()
        ->assertSee('共 1 筆')
        ->assertSee('CUP-777')
        ->assertSee('MO2612150000000701');
});
