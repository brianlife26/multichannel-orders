<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Channels\MomoImporter;
use App\Services\Channels\ShopeeImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** 模擬訂單檔用到的商品，每樣庫存 50。 */
function importerProducts(int $stock = 50): void
{
    foreach (['BAG-001' => 890, 'CUP-001' => 650, 'SOAP-001' => 280, 'CNDL-001' => 480,
        'PILW-001' => 720, 'NOTE-001' => 350, 'TEA-001' => 420] as $sku => $price) {
        Product::factory()->stock($stock)->create(['sku' => $sku, 'price' => $price]);
    }
}

function importerMockFile(string $name): string
{
    return database_path("mock-data/{$name}");
}

/** 寫一份暫存 CSV，回傳路徑。 */
function importerTempCsv(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'import');
    file_put_contents($path, $content);

    return $path;
}

/** @return array<string, int> sku => 庫存 */
function importerStocks(): array
{
    return Product::orderBy('sku')->pluck('stock', 'sku')->all();
}

it('imports the mock shopee file into unified orders and reserves shared stock', function () {
    importerProducts();

    $result = app(ShopeeImporter::class)->import(importerMockFile('mock-shopee-orders.csv'));

    expect($result->total)->toBe(5)
        ->and($result->succeeded)->toBe(5)
        ->and($result->failed)->toBe(0)
        ->and($result->errors)->toBe([]);

    $order = Order::where('channel_order_no', 'MOCK-SP-0001')->with('items.product')->firstOrFail();
    expect($order->channel)->toBe('shopee')
        ->and($order->order_no)->toMatch('/^MO\d{16}$/')
        ->and($order->status)->toBe('pending')
        ->and($order->payment_status)->toBe('paid')
        ->and($order->shipping_status)->toBe('pending')
        ->and($order->recipient_name)->toBe('模擬買家甲')
        ->and($order->recipient_phone)->toBe('0900-000-001')
        ->and($order->recipient_email)->toBeNull()
        ->and($order->total)->toBe(890 + 2 * 280)
        ->and($order->items->map(fn ($i) => [$i->product->sku, $i->quantity, $i->unit_price])->all())
        ->toBe([['BAG-001', 1, 890], ['SOAP-001', 2, 280]]);

    // SOAP-001 出現在 0001（2 件）與 0005（1 件）
    expect(importerStocks()['SOAP-001'])->toBe(47)
        ->and(importerStocks()['TEA-001'])->toBe(47);

    $movements = StockMovement::where('order_id', $order->id)->orderBy('product_id')->get();
    expect($movements->pluck('change')->all())->toBe([-1, -2])
        ->and($movements->pluck('reason')->unique()->all())->toBe([StockMovement::REASON_ORDER]);
});

it('imports the mock momo file with its own columns', function () {
    importerProducts();

    $result = app(MomoImporter::class)->import(importerMockFile('mock-momo-orders.csv'));

    expect([$result->total, $result->succeeded, $result->failed])->toBe([5, 5, 0]);

    $order = Order::where('channel_order_no', 'MOCK-MM-0002')->firstOrFail();
    expect($order->channel)->toBe('momo')
        ->and($order->recipient_name)->toBe('模擬收件人二')
        ->and($order->recipient_phone)->toBe('0900-100-002')
        ->and($order->recipient_email)->toBe('mock-buyer-2@example.com')
        ->and($order->total)->toBe(890 + 420)
        ->and($order->items)->toHaveCount(2);

    expect(importerStocks()['SOAP-001'])->toBe(46)
        ->and(Order::where('channel', 'momo')->count())->toBe(5);
});

it('reports failed orders with line numbers and keeps the good ones', function () {
    importerProducts();
    $before = importerStocks();

    $result = app(ShopeeImporter::class)->import(importerMockFile('mock-shopee-orders-with-errors.csv'));

    expect([$result->total, $result->succeeded, $result->failed])->toBe([4, 1, 3])
        ->and($result->errors)->toBe([
            '第 3 列（MOCK-SP-9002）：找不到商品貨號 NOPE-404',
            '第 4 列（MOCK-SP-9003）：第 4 列數量必須是 1 以上的整數',
            '第 5 列（MOCK-SP-9004）：缺少收件人電話',
        ]);

    expect(Order::pluck('channel_order_no')->all())->toBe(['MOCK-SP-9001']);

    $after = importerStocks();
    expect($after['SOAP-001'])->toBe($before['SOAP-001'] - 1)
        ->and($after['CUP-001'])->toBe($before['CUP-001'])
        ->and($after['TEA-001'])->toBe($before['TEA-001']);
});

it('fails an order without stock and leaves no order or stock change behind', function () {
    importerProducts();
    Product::where('sku', 'TEA-001')->update(['stock' => 2]);   // MOCK-SP-0003 要 3 件
    $before = importerStocks();

    $result = app(ShopeeImporter::class)->import(importerMockFile('mock-shopee-orders.csv'));

    expect([$result->succeeded, $result->failed])->toBe([4, 1])
        ->and($result->errors[0])->toStartWith('第 5、6 列（MOCK-SP-0003）：庫存不足：TEA-001 需要 3 件，只剩 2 件');

    expect(Order::where('channel_order_no', 'MOCK-SP-0003')->exists())->toBeFalse()
        ->and(importerStocks()['TEA-001'])->toBe(2)
        ->and(importerStocks()['NOTE-001'])->toBe($before['NOTE-001']);
});

it('skips an order that already exists for the channel without touching stock', function () {
    importerProducts();
    app(ShopeeImporter::class)->import(importerMockFile('mock-shopee-orders.csv'));
    $stocks = importerStocks();
    $movements = StockMovement::count();

    $path = importerTempCsv(implode("\n", [
        '資料來源,訂單編號,訂單成立日期,訂單狀態,商品選項貨號,商品名稱,數量,商品活動價格,收件者姓名,收件者電話',
        '模擬資料,MOCK-SP-0002,2026-12-10 14:40,待出貨,CUP-001,不鏽鋼保溫杯,1,650,模擬買家乙,0900-000-002',
    ]));

    $result = app(ShopeeImporter::class)->import($path);

    expect([$result->total, $result->succeeded, $result->failed])->toBe([1, 0, 1])
        ->and($result->errors)->toBe(['第 2 列（MOCK-SP-0002）：這張訂單已經匯入過，略過不重複建立'])
        ->and(Order::where('channel_order_no', 'MOCK-SP-0002')->count())->toBe(1)
        ->and(importerStocks())->toBe($stocks)
        ->and(StockMovement::count())->toBe($movements);
});

it('treats the same channel order number on another channel as a different order', function () {
    importerProducts();
    $shopeeCsv = implode("\n", [
        '資料來源,訂單編號,訂單成立日期,訂單狀態,商品選項貨號,商品名稱,數量,商品活動價格,收件者姓名,收件者電話',
        '模擬資料,MOCK-SAME-1,2026-12-10 14:40,待出貨,CUP-001,不鏽鋼保溫杯,1,650,模擬買家,0900-000-009',
    ]);
    $momoCsv = implode("\n", [
        '資料來源,訂單號碼,轉單日,品號,品名,訂購數量,售價,收件人,收件人手機,收件人電子信箱',
        '模擬資料,MOCK-SAME-1,2026/12/10,CUP-001,不鏽鋼保溫杯,1,650,模擬收件人,0900-100-009,mock@example.com',
    ]);

    expect(app(ShopeeImporter::class)->import(importerTempCsv($shopeeCsv))->succeeded)->toBe(1)
        ->and(app(MomoImporter::class)->import(importerTempCsv($momoCsv))->succeeded)->toBe(1)
        ->and(Order::where('channel_order_no', 'MOCK-SAME-1')->pluck('channel')->sort()->values()->all())
        ->toBe(['momo', 'shopee']);
});

it('rejects a file whose columns belong to another channel', function () {
    importerProducts();

    $result = app(ShopeeImporter::class)->import(importerMockFile('mock-momo-orders.csv'));

    expect([$result->total, $result->succeeded, $result->failed])->toBe([0, 0, 0])
        ->and($result->errors[0])->toStartWith('缺少欄位：訂單編號')
        ->and(Order::count())->toBe(0);
});

it('reads a csv saved with a utf-8 bom and blank lines', function () {
    importerProducts();
    $path = importerTempCsv("\u{FEFF}".implode("\n", [
        '訂單號碼,品號,訂購數量,售價,收件人,收件人手機,收件人電子信箱',
        'MOCK-MM-BOM,SOAP-001,1,280,模擬收件人,0900-100-010,',
        '',
    ]));

    $result = app(MomoImporter::class)->import($path);

    expect([$result->total, $result->succeeded])->toBe([1, 1])
        ->and(Order::where('channel_order_no', 'MOCK-MM-BOM')->value('recipient_email'))->toBeNull();
});
