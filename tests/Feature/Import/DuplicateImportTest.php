<?php

use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    foreach (['BAG-001', 'CUP-001', 'SOAP-001', 'CNDL-001', 'PILW-001', 'NOTE-001', 'TEA-001'] as $sku) {
        Product::factory()->stock(50)->create(['sku' => $sku]);
    }

    $this->support = User::factory()->withRole(Role::SUPPORT)->create();
});

/** 目前的訂單、訂單明細、庫存、庫存異動快照。 */
function duplicateImportSnapshot(): array
{
    return [
        'orders' => Order::orderBy('id')->pluck('channel_order_no', 'id')->all(),
        'order_items' => OrderItem::count(),
        'stocks' => Product::orderBy('sku')->pluck('stock', 'sku')->all(),
        'stock_movements' => StockMovement::count(),
    ];
}

/** 從後台匯入頁上傳一份模擬訂單檔。 */
function duplicateImportUpload($test, string $channel, string $mockFile): void
{
    $file = new UploadedFile(database_path("mock-data/{$mockFile}"), $mockFile, 'text/csv', null, true);

    $test->actingAs($test->support)
        ->post(route('admin.imports.store'), ['channel' => $channel, 'file' => $file])
        ->assertRedirect(route('admin.imports'));
}

test('同一份檔案從匯入頁上傳兩次，第二次不產生重複訂單、不重複扣庫存', function (string $channel, string $mockFile) {
    duplicateImportUpload($this, $channel, $mockFile);

    $afterFirst = duplicateImportSnapshot();
    expect($afterFirst['orders'])->toHaveCount(5)
        ->and($afterFirst['stock_movements'])->toBeGreaterThan(0);

    duplicateImportUpload($this, $channel, $mockFile);

    expect(duplicateImportSnapshot())->toBe($afterFirst);

    [$first, $second] = ImportBatch::orderBy('id')->get()->all();
    expect([$first->total, $first->succeeded, $first->failed])->toBe([5, 5, 0])
        ->and([$second->total, $second->succeeded, $second->failed])->toBe([5, 0, 5])
        ->and($second->errors)->toHaveCount(5)
        ->each->toEndWith('這張訂單已經匯入過，略過不重複建立');
})->with([
    '蝦皮' => ['shopee', 'mock-shopee-orders.csv'],
    'momo' => ['momo', 'mock-momo-orders.csv'],
]);

test('部分成功的檔案再匯入一次：已成功的略過，原本失敗的仍然失敗，不會多出訂單', function () {
    duplicateImportUpload($this, 'shopee', 'mock-shopee-orders-with-errors.csv');
    $afterFirst = duplicateImportSnapshot();
    expect($afterFirst['orders'])->toBe([array_key_first($afterFirst['orders']) => 'MOCK-SP-9001']);

    duplicateImportUpload($this, 'shopee', 'mock-shopee-orders-with-errors.csv');

    expect(duplicateImportSnapshot())->toBe($afterFirst);

    $second = ImportBatch::orderByDesc('id')->first();
    expect([$second->total, $second->succeeded, $second->failed])->toBe([4, 0, 4])
        ->and($second->errors[0])->toBe('第 2 列（MOCK-SP-9001）：這張訂單已經匯入過，略過不重複建立');
});
