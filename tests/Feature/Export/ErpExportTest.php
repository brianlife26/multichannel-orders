<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Export\ErpExporter;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\SalesReport;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->owner = User::factory()->withRole(Role::OWNER)->create();
});

/** 建一張訂單（下單時間用 UTC 寫），$items 是 [商品, 數量, 單價] 的清單。 */
function exportOrder(array $attributes, string $createdAtUtc, array $items = []): Order
{
    $order = Order::factory()
        ->channel($attributes['channel'] ?? 'website')
        ->create([...$attributes, 'created_at' => CarbonImmutable::parse($createdAtUtc, 'UTC')]);

    foreach ($items as [$product, $quantity, $unitPrice]) {
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
        ]);
    }

    return $order;
}

/**
 * 用標準 CSV 解析器把下載內容讀回來（去掉 BOM），第一列是欄位名稱。
 *
 * @return list<array<string, string>> 每一列：欄位名稱 => 值
 */
function exportCsvRows(string $csv): array
{
    $handle = fopen('php://memory', 'r+');
    fwrite($handle, substr($csv, strlen(ErpExporter::BOM)));
    rewind($handle);

    $headers = fgetcsv($handle, escape: '');
    $rows = [];

    while (($line = fgetcsv($handle, escape: '')) !== false) {
        $rows[] = array_combine($headers, $line);
    }

    fclose($handle);

    return $rows;
}

test('下載的 CSV：UTF-8 BOM、CRLF、第一列是欄位名稱、檔名帶期間', function () {
    $response = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-01', 'to' => '2026-12-15'])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename="erp-orders-20261201-20261215.csv"');

    $csv = $response->getContent();

    expect(str_starts_with($csv, ErpExporter::BOM))->toBeTrue()
        ->and($csv)->toBe(ErpExporter::BOM.implode(',', ErpExporter::HEADERS)."\r\n");
});

test('一個品項一列，訂單欄位每列重複；小計是數量乘單價；下單日期是台北時間', function () {
    $mug = Product::factory()->create(['sku' => 'MUG-01', 'name' => '馬克杯']);
    $bag = Product::factory()->create(['sku' => 'BAG-01', 'name' => '托特包']);

    // UTC 12/9 17:30 = 台北 12/10 01:30
    exportOrder(
        ['order_no' => 'MO-A', 'channel' => 'shopee', 'channel_order_no' => 'SP-123', 'status' => 'processing', 'payment_status' => 'paid', 'total' => 1300],
        '2026-12-09 17:30:00',
        [[$mug, 2, 250], [$bag, 1, 800]],
    );

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    expect(exportCsvRows($csv))->toBe([
        [
            '訂單編號' => 'MO-A', '通路' => 'shopee', '通路訂單號' => 'SP-123', '下單日期' => '2026-12-10',
            '訂單狀態' => 'processing', '付款狀態' => 'paid', 'SKU' => 'MUG-01', '品名' => '馬克杯',
            '數量' => '2', '單價' => '250', '小計' => '500', '訂單總額' => '1300',
        ],
        [
            '訂單編號' => 'MO-A', '通路' => 'shopee', '通路訂單號' => 'SP-123', '下單日期' => '2026-12-10',
            '訂單狀態' => 'processing', '付款狀態' => 'paid', 'SKU' => 'BAG-01', '品名' => '托特包',
            '數量' => '1', '單價' => '800', '小計' => '800', '訂單總額' => '1300',
        ],
    ]);
});

test('已取消不匯出、未付款照樣匯出、期間外不匯出（台北時間切日）', function () {
    $product = Product::factory()->create();

    exportOrder(['order_no' => 'IN-UNPAID', 'payment_status' => 'unpaid'], '2026-12-13 16:00:00', [[$product, 1, 100]]);      // 台北 12/14 00:00
    exportOrder(['order_no' => 'IN-FAILED', 'payment_status' => 'failed'], '2026-12-14 15:59:59', [[$product, 1, 100]]);      // 台北 12/14 23:59:59
    exportOrder(['order_no' => 'CANCELLED', 'status' => 'cancelled', 'payment_status' => 'paid'], '2026-12-14 04:00:00', [[$product, 1, 100]]);
    exportOrder(['order_no' => 'BEFORE'], '2026-12-13 15:59:59', [[$product, 1, 100]]);                                         // 台北 12/13
    exportOrder(['order_no' => 'AFTER'], '2026-12-14 16:00:00', [[$product, 1, 100]]);                                          // 台北 12/15

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-14', 'to' => '2026-12-14'])
        ->assertOk()->getContent();

    $rows = exportCsvRows($csv);

    expect(array_column($rows, '訂單編號'))->toBe(['IN-UNPAID', 'IN-FAILED'])
        ->and(array_column($rows, '付款狀態'))->toBe(['unpaid', 'failed']);
});

test('沒有品項的訂單也出一列，品項欄位留空；官網訂單的通路訂單號留空', function () {
    exportOrder(['order_no' => 'NO-ITEMS', 'channel' => 'website', 'total' => 0], '2026-12-10 04:00:00');

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    $rows = exportCsvRows($csv);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['訂單編號'])->toBe('NO-ITEMS')
        ->and($rows[0]['通路訂單號'])->toBe('')
        ->and([$rows[0]['SKU'], $rows[0]['品名'], $rows[0]['數量'], $rows[0]['單價'], $rows[0]['小計']])->toBe(['', '', '', '', '']);
});

test('品名有逗號、雙引號、換行時，CSV 解析器讀回來跟原文一樣', function () {
    $product = Product::factory()->create(['name' => "禮盒, 大\"號\"\n第二行"]);
    exportOrder(['order_no' => 'MO-Q'], '2026-12-10 04:00:00', [[$product, 1, 100]]);

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    expect(exportCsvRows($csv)[0]['品名'])->toBe("禮盒, 大\"號\"\n第二行");
});

test('文字欄位開頭像公式時前面補單引號，避免 CSV 注入', function (string $name, string $expected) {
    $product = Product::factory()->create(['name' => $name]);
    exportOrder(['order_no' => 'MO-F'], '2026-12-10 04:00:00', [[$product, 1, 100]]);

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    expect(exportCsvRows($csv)[0]['品名'])->toBe($expected);
})->with([
    '等號' => ['=HYPERLINK("http://example.com")', '\'=HYPERLINK("http://example.com")'],
    '加號' => ['+1+1', "'+1+1"],
    '減號' => ['-1+1', "'-1+1"],
    '小老鼠' => ['@SUM(A1)', "'@SUM(A1)"],
    '一般品名' => ['保溫杯', '保溫杯'],
]);

test('依下單時間由舊到新排序', function () {
    $product = Product::factory()->create();
    exportOrder(['order_no' => 'LATE'], '2026-12-10 09:00:00', [[$product, 1, 100]]);
    exportOrder(['order_no' => 'EARLY'], '2026-12-10 01:00:00', [[$product, 1, 100]]);

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    expect(array_column(exportCsvRows($csv), '訂單編號'))->toBe(['EARLY', 'LATE']);
});

test('匯出的訂單張數等於同一期間報表的訂單數', function () {
    $product = Product::factory()->create();
    exportOrder(['order_no' => 'A', 'channel' => 'website'], '2026-12-02 04:00:00', [[$product, 1, 100], [$product, 2, 100]]);
    exportOrder(['order_no' => 'B', 'channel' => 'shopee', 'payment_status' => 'paid'], '2026-12-03 04:00:00', [[$product, 1, 100]]);
    exportOrder(['order_no' => 'C', 'channel' => 'momo', 'status' => 'cancelled'], '2026-12-04 04:00:00', [[$product, 1, 100]]);
    exportOrder(['order_no' => 'D', 'channel' => 'momo'], '2026-12-05 04:00:00');

    $period = ReportPeriod::fromInput('2026-12-01', '2026-12-31');
    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), $period->query())
        ->assertOk()->getContent();

    $exportedOrders = array_values(array_unique(array_column(exportCsvRows($csv), '訂單編號')));

    expect($exportedOrders)->toBe(['A', 'B', 'D'])
        ->and(count($exportedOrders))->toBe((new SalesReport)->summarize($period)['total']['orders']);
});

test('docs/erp-export.md 的欄位表跟程式的欄位名稱、順序一致', function () {
    $doc = file_get_contents(base_path('docs/erp-export.md'));

    preg_match('/## 欄位\s*\n(.*?)(?:\n## |\z)/s', $doc, $section);
    preg_match_all('/^\|\s*(\d+)\s*\|\s*([^|]+?)\s*\|/m', $section[1] ?? '', $matches);

    expect($matches[1])->toBe(array_map('strval', range(1, count(ErpExporter::HEADERS))))
        ->and($matches[2])->toBe(ErpExporter::HEADERS);
});

test('沒帶期間時匯出本月；期間格式不對時回匯出頁顯示錯誤', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 04:00:00', 'UTC'));

    $this->actingAs($this->owner)
        ->post(route('admin.exports.download'))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="erp-orders-20261201-20261215.csv"');

    $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-02-31', 'to' => '2026-03-01'])
        ->assertRedirect(route('admin.exports'))
        ->assertSessionHasErrors('period');

    $this->actingAs($this->owner)
        ->get(route('admin.exports'))
        ->assertOk()
        ->assertSee('value="2026-12-01"', false)
        ->assertSee('value="2026-12-15"', false);
});

test('只有 exports.run 的角色能開匯出頁和下載', function (string $role) {
    $user = User::factory()->withRole($role)->create();
    $expected = $user->hasPermission('exports.run') ? 200 : 403;

    $this->actingAs($user)->get(route('admin.exports'))->assertStatus($expected);
    $this->actingAs($user)->post(route('admin.exports.download'))->assertStatus($expected);
})->with([Role::OWNER, Role::SUPPORT, Role::WAREHOUSE]);

test('沒登入不能下載', function () {
    $this->post(route('admin.exports.download'))->assertRedirect(route('login'));
});

test('四個文字欄位開頭像公式時都補單引號（含 Tab、CR 開頭）', function (string $prefix) {
    $product = Product::factory()->create(['sku' => $prefix.'SKU', 'name' => $prefix.'品名']);
    exportOrder(
        ['order_no' => $prefix.'NO', 'channel' => 'shopee', 'channel_order_no' => $prefix.'SP'],
        '2026-12-10 04:00:00',
        [[$product, 1, 100]],
    );

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    $row = exportCsvRows($csv)[0];

    expect([$row['訂單編號'], $row['通路訂單號'], $row['SKU'], $row['品名']])
        ->toBe(["'{$prefix}NO", "'{$prefix}SP", "'{$prefix}SKU", "'{$prefix}品名"]);
})->with([
    '等號' => ['='],
    '加號' => ['+'],
    '減號' => ['-'],
    '小老鼠' => ['@'],
    'Tab' => ["\t"],
    'CR' => ["\r"],
]);

test('匯出的期間：只填一邊當作只匯那一天，起日晚於迄日時對調，檔名跟著實際期間', function (array $input, string $filename, array $expectedOrders) {
    $product = Product::factory()->create();
    exportOrder(['order_no' => 'DAY-10'], '2026-12-09 20:00:00', [[$product, 1, 100]]); // 台北 12/10 04:00
    exportOrder(['order_no' => 'DAY-11'], '2026-12-10 20:00:00', [[$product, 1, 100]]); // 台北 12/11 04:00

    $response = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), $input)
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="'.$filename.'"');

    expect(array_column(exportCsvRows($response->getContent()), '訂單編號'))->toBe($expectedOrders);
})->with([
    '只填起日' => [['from' => '2026-12-10'], 'erp-orders-20261210-20261210.csv', ['DAY-10']],
    '只填迄日' => [['to' => '2026-12-11'], 'erp-orders-20261211-20261211.csv', ['DAY-11']],
    '起迄顛倒' => [['from' => '2026-12-11', 'to' => '2026-12-10'], 'erp-orders-20261210-20261211.csv', ['DAY-10', 'DAY-11']],
]);

test('期間格式不對時，匯出頁上看得到錯誤訊息', function () {
    $this->actingAs($this->owner)
        ->from(route('admin.exports'))
        ->followingRedirects()
        ->post(route('admin.exports.download'), ['from' => '2026-12-01', 'to' => 'not-a-date'])
        ->assertOk()
        ->assertSee('data-testid="export-error"', false)
        ->assertSee('期間格式不對，請重新選擇日期。');
});

test('下單時間相同時依訂單內部編號排序；同一張訂單的品項依建立順序', function () {
    $bProduct = Product::factory()->create(['sku' => 'B-SKU']);
    $aProduct = Product::factory()->create(['sku' => 'A-SKU']);
    $sameTime = '2026-12-10 04:00:00';

    // 先建的 id 小；訂單編號和 SKU 故意取成字母順序相反，排錯就看得出來
    exportOrder(['order_no' => 'Z-FIRST'], $sameTime, [[$bProduct, 1, 100], [$aProduct, 1, 100]]);
    exportOrder(['order_no' => 'A-SECOND'], $sameTime, [[$aProduct, 1, 100]]);

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    $rows = exportCsvRows($csv);

    expect(array_map(fn ($row) => $row['訂單編號'].'/'.$row['SKU'], $rows))
        ->toBe(['Z-FIRST/B-SKU', 'Z-FIRST/A-SKU', 'A-SECOND/A-SKU']);
});

test('訂單超過一批（200 張）時，跨批不重複也不漏', function () {
    // 同一個下單時間，排序只靠訂單 id，最容易在批次交界重複或漏掉
    $orders = Order::factory()->count(405)->create(['created_at' => CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC')]);

    $csv = $this->actingAs($this->owner)
        ->post(route('admin.exports.download'), ['from' => '2026-12-10', 'to' => '2026-12-10'])
        ->assertOk()->getContent();

    expect(array_column(exportCsvRows($csv), '訂單編號'))
        ->toBe($orders->sortBy('id')->pluck('order_no')->values()->all());
});

test('同一個人一分鐘內第 11 次下載回 429', function () {
    for ($i = 1; $i <= 10; $i++) {
        $this->actingAs($this->owner)->post(route('admin.exports.download'))->assertOk();
    }

    $this->actingAs($this->owner)->post(route('admin.exports.download'))->assertStatus(429);
});

test('下載網址只收 POST，用 GET 打回 405', function () {
    // 用 JSON 請求：測試環境開著除錯模式時，405 的 HTML 錯誤頁要算四十秒左右
    $this->actingAs($this->owner)
        ->getJson(route('admin.exports.download'))
        ->assertStatus(405);
});
