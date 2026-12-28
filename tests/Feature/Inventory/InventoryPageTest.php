<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    $this->warehouse = User::factory()->withRole(Role::WAREHOUSE)->create();
});

/** 取出指定表格裡，帶有某個屬性值的那一列文字（空白壓成一格）。 */
function inventoryRowText(string $html, string $attribute, string $value): ?string
{
    if (! preg_match('/<tr '.$attribute.'="'.preg_quote($value, '/').'">(.*?)<\/tr>/s', $html, $row)) {
        return null;
    }

    return trim(preg_replace('/\s+/u', ' ', strip_tags($row[1])));
}

test('列出每個商品的庫存與門檻，等於門檻也標示低庫存', function () {
    Product::factory()->stock(6)->create(['sku' => 'OK-1', 'name' => '保溫杯', 'low_stock_threshold' => 5]);
    Product::factory()->stock(5)->create(['sku' => 'LOW-1', 'name' => '手工皂', 'low_stock_threshold' => 5]);

    $html = $this->actingAs($this->warehouse)->get(route('admin.inventory'))->assertOk()->getContent();

    expect(inventoryRowText($html, 'data-sku', 'OK-1'))->toStartWith('OK-1 保溫杯 6 5 正常')
        ->and(inventoryRowText($html, 'data-sku', 'LOW-1'))->toStartWith('LOW-1 手工皂 5 5 低庫存');
});

test('列出庫存異動的增減、原因與訂單編號', function () {
    $product = Product::factory()->create(['sku' => 'SKU-1', 'name' => '保溫杯']);
    $order = Order::factory()->create();
    $sold = StockMovement::create(['product_id' => $product->id, 'order_id' => $order->id, 'change' => -2, 'reason' => StockMovement::REASON_ORDER]);
    $restocked = StockMovement::create(['product_id' => $product->id, 'change' => 30, 'reason' => StockMovement::REASON_ADJUST]);

    $html = $this->actingAs($this->warehouse)->get(route('admin.inventory'))->assertOk()->getContent();

    expect(inventoryRowText($html, 'data-movement-id', (string) $sold->id))->toEndWith("SKU-1 保溫杯 -2 訂單扣庫存 {$order->order_no}")
        ->and(inventoryRowText($html, 'data-movement-id', (string) $restocked->id))->toEndWith('SKU-1 保溫杯 +30 補貨 —');
});

test('庫存異動只列最近 20 筆，新的在上面', function () {
    $product = Product::factory()->create();
    $ids = collect(range(1, 21))->map(fn (int $n) => StockMovement::create([
        'product_id' => $product->id, 'change' => $n, 'reason' => StockMovement::REASON_ADJUST,
    ])->id);

    $html = $this->actingAs($this->warehouse)->get(route('admin.inventory'))->assertOk()->getContent();
    preg_match_all('/data-movement-id="(\d+)"/', $html, $listed);

    expect(array_map('intval', $listed[1]))->toBe($ids->reverse()->take(20)->values()->all());
});
