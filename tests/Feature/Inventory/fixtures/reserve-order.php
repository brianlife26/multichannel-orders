<?php

/**
 * 超賣測試用的子程序：開一個獨立的 PHP 程序與資料庫連線，對指定訂單呼叫 InventoryService::reserve()。
 * 由 tests/Feature/Inventory/OversellTest.php 同時啟動兩個。
 *
 * 輸出：第一行 ready（已開機、已連上資料庫、即將扣庫存），第二行 JSON {"result": ..., "waited_ms": ...}。
 */

use App\Models\Order;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../../../vendor/autoload.php';

$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$order = Order::findOrFail((int) $argv[1]);
$service = $app->make(InventoryService::class);

// 先連上資料庫再報 ready，等待時間才不會把建立連線算進去。
$app['db']->connection()->getPdo();

echo "ready\n";
flush();

$started = hrtime(true);

try {
    $service->reserve($order);
    $result = 'reserved';
} catch (InsufficientStockException) {
    $result = 'insufficient';
} catch (Throwable $e) {
    $result = 'error: '.$e::class.': '.$e->getMessage();
}

echo json_encode([
    'result' => $result,
    'waited_ms' => intdiv(hrtime(true) - $started, 1_000_000),
], JSON_UNESCAPED_UNICODE)."\n";
