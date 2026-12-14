<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/*
 * 故事 1：三個通路共用庫存，最後一件同時被兩張訂單搶，只能有一張成功。
 *
 * 同一個 PHP 程序裡的程式碼是一行一行跑的，模擬不出「同時」。這裡開兩個真的子程序，
 * 各自有自己的資料庫連線，跟正式環境兩個請求同時進來一樣。
 *
 * 為了讓兩邊一定撞在一起：測試先用自己的連線鎖住商品列，等兩個子程序都開好機、
 * 都在排隊等鎖，再放開鎖，讓它們同時搶。
 *
 * 子程序要看得到測試建的資料，所以這支不能用 RefreshDatabase（資料包在沒 commit 的交易裡），
 * 改用 DatabaseTruncation，並在結束時清掉本測試寫的表，不影響其他測試。
 */

uses(DatabaseTruncation::class);

afterEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    foreach (['stock_movements', 'order_items', 'orders', 'products'] as $table) {
        DB::table($table)->truncate();
    }
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
});

/** 測試握著鎖、讓兩個子程序排隊的時間（毫秒）。 */
const OVERSELL_HOLD_LOCK_MS = 800;

/** 啟動一個子程序對指定訂單扣庫存。 */
function startReserveProcess(Order $order): InvokedProcess
{
    return Process::path(base_path())
        ->env([
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => DB::connection()->getDatabaseName(),
        ])
        ->timeout(60)
        ->start(['php', 'tests/Feature/Inventory/fixtures/reserve-order.php', (string) $order->id]);
}

test('Oversell：庫存剩 1 件、兩張訂單同時扣，只有一張成功', function () {
    $product = Product::factory()->stock(1)->create(['sku' => 'LAST-ONE']);

    $orders = collect(['website', 'shopee'])->map(function (string $channel) use ($product) {
        $order = Order::factory()->channel($channel)->create();
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1]);

        return $order;
    });

    // 先鎖住商品列，兩個子程序都會卡在 InventoryService 的 lockForUpdate。
    DB::beginTransaction();
    Product::whereKey($product->id)->lockForUpdate()->first();

    $processes = $orders->map(fn (Order $order) => startReserveProcess($order));

    // 等兩個子程序都開好機、報 ready。
    $deadline = microtime(true) + 30;
    while ($processes->contains(fn (InvokedProcess $p) => ! str_contains($p->output(), 'ready'))) {
        if (microtime(true) > $deadline) {
            DB::rollBack();
            $processes->each->signal(SIGKILL);
            $this->fail('子程序 30 秒內沒有報 ready：'.$processes->map->errorOutput()->implode("\n"));
        }
        usleep(20_000);
    }

    // 再多握一下鎖，確保兩邊都已送出 SELECT ... FOR UPDATE 在排隊，然後同時放行。
    usleep(OVERSELL_HOLD_LOCK_MS * 1000);
    DB::commit();

    $reports = $processes->map(function (InvokedProcess $process) {
        $result = $process->wait();
        expect($result->successful())->toBeTrue($result->errorOutput());

        $lines = array_values(array_filter(explode("\n", trim($result->output()))));

        return json_decode(end($lines), true);
    });

    // 兩個子程序真的同時卡在同一把鎖上：放鎖之前都已經在等。
    $reports->each(fn (array $report) => expect($report['waited_ms'])->toBeGreaterThanOrEqual(intdiv(OVERSELL_HOLD_LOCK_MS, 2)));

    // 一張成功、一張庫存不足；不是兩張都成功，也不是資料庫報錯。
    expect($reports->pluck('result')->sort()->values()->all())->toBe(['insufficient', 'reserved'])
        ->and($product->fresh()->stock)->toBe(0)
        ->and(StockMovement::where('product_id', $product->id)->pluck('change')->all())->toBe([-1]);
});
