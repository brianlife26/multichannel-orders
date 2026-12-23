<?php

// demo:reset 會真的跑 migrate:fresh，不能包在 RefreshDatabase 的交易裡（MySQL 刪表會自動 commit）。
// 這支檔案每個測試前後都自己重建空的資料表，跑完留給其他測試的仍是空資料庫。

use App\Console\Commands\DemoResetCommand;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoOrderSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;

beforeEach(function () {
    $this->artisan('migrate:fresh')->assertSuccessful();
});

afterEach(function () {
    $this->artisan('migrate:fresh')->assertSuccessful();
});

/** 把 demo 資料整理成不含 id 與時間的內容，用來比對兩次產生的資料是否一樣。 */
function demoResetSnapshot(): array
{
    return Order::with('items.product')->orderBy('order_no')->get()
        ->map(fn (Order $order) => [
            $order->channel, $order->status, $order->payment_status, $order->shipping_status,
            $order->recipient_name, $order->recipient_phone, $order->total,
            $order->items->map(fn (OrderItem $item) => [$item->product->sku, $item->quantity])->all(),
        ])
        ->sortBy(fn (array $row) => json_encode($row))
        ->values()
        ->all();
}

test('不是 demo 環境時拒絕重設，資料原封不動', function () {
    $this->seed(DatabaseSeeder::class);
    Order::factory()->create();
    $before = Order::count();

    $this->artisan('demo:reset')
        ->expectsOutputToContain('APP_ENV=demo')
        ->assertFailed();

    expect(Order::count())->toBe($before)
        ->and($before)->toBe(DemoOrderSeeder::ORDER_COUNT + 1);
});

test('demo 環境重設後，多出來的資料清掉，回到 demo 初始狀態', function () {
    $this->app['env'] = DemoResetCommand::DEMO_ENV;
    $this->seed(DatabaseSeeder::class);

    Order::factory()->count(3)->create();
    User::factory()->create(['email' => 'visitor@example.com']);
    $limited = Product::where('sku', 'LTD-001')->firstOrFail();
    $limited->decrement('stock');

    $this->artisan('demo:reset')->assertSuccessful();

    expect(Order::count())->toBe(DemoOrderSeeder::ORDER_COUNT)
        ->and(Product::count())->toBe(count(DemoOrderSeeder::PRODUCTS))
        ->and(User::pluck('email')->sort()->values()->all())
        ->toEqual(collect(DemoUserSeeder::USERS)->pluck('email')->sort()->values()->all())
        ->and(Product::where('sku', 'LTD-001')->value('stock'))->toBe(1);
});

test('demo 環境重設後，三組 demo 帳號都能用 demo 密碼登入', function () {
    $this->app['env'] = DemoResetCommand::DEMO_ENV;

    $this->artisan('demo:reset')->assertSuccessful();

    // 切回 testing：Laravel 只在 testing 環境略過 CSRF 檢查，留在 demo 環境送登入表單會回 419。
    $this->app['env'] = 'testing';

    foreach (DemoUserSeeder::USERS as $role => $account) {
        $this->post('/login', ['email' => $account['email'], 'password' => DemoUserSeeder::PASSWORD])
            ->assertRedirect('/admin');

        $user = User::where('email', $account['email'])->firstOrFail();
        $this->assertAuthenticatedAs($user);
        expect($user->role->name)->toBe($role);

        $this->post('/logout');
        $this->assertGuest();
    }

    expect(Role::count())->toBe(3);
});

test('每天重設產生的 demo 訂單內容都一樣', function () {
    $this->seed(DatabaseSeeder::class);
    $first = demoResetSnapshot();

    $this->artisan('migrate:fresh')->assertSuccessful();
    $this->seed(DatabaseSeeder::class);

    expect(demoResetSnapshot())->toEqual($first)
        ->and($first)->toHaveCount(DemoOrderSeeder::ORDER_COUNT);
});

test('seeder 不用 Faker 與 factory（demo 主機以 --no-dev 安裝，沒有 Faker）', function () {
    $offending = collect(glob(database_path('seeders/*.php')))
        ->filter(fn (string $path) => preg_match('/\bfake\(|::factory\(|Faker\\\\/', file_get_contents($path)))
        ->map(fn (string $path) => basename($path))
        ->values()
        ->all();

    expect($offending)->toBe([]);
});

test('排程每天台北時間 04:00 跑 demo:reset，只在 demo 環境', function () {
    $this->app->make(Kernel::class)->all();

    $events = collect($this->app->make(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains($event->command.$event->description, 'demo:reset'))
        ->values();

    expect($events)->toHaveCount(1);

    $event = $events->first();
    expect($event->expression)->toBe('0 4 * * *')
        ->and($event->timezone)->toBe('Asia/Taipei')
        ->and($event->runsInEnvironment('demo'))->toBeTrue()
        ->and($event->runsInEnvironment('local'))->toBeFalse()
        ->and($event->runsInEnvironment('production'))->toBeFalse();

    // 真的執行排程這一筆，確認資料會重設。
    $this->app['env'] = DemoResetCommand::DEMO_ENV;
    Order::factory()->create();
    $event->run($this->app);

    expect($event->exitCode)->toBe(0)
        ->and(Order::count())->toBe(DemoOrderSeeder::ORDER_COUNT);
});

test('排程不用 demo 主機停用的 PHP 函式（proc_open、pcntl_signal）', function () {
    $this->app->make(Kernel::class)->all();

    // Schedule::command、Schedule::exec 會用 proc_open 另開程序；Schedule::call 是 CallbackEvent，不會。
    // releaseOnTerminationSignals 開著時，PHP 有 pcntl 擴充就會呼叫 pcntl_signal。
    $offending = collect($this->app->make(Schedule::class)->events())
        ->reject(fn (Event $event) => $event instanceof CallbackEvent && ! $event->releaseOnTerminationSignals)
        ->map(fn (Event $event) => $event->getSummaryForDisplay())
        ->values()
        ->all();

    expect($offending)->toBe([]);
});
