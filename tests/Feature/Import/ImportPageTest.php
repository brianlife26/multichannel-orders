<?php

use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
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

/** 把模擬訂單檔包成上傳檔，檔名可以換掉。 */
function importPageUpload(string $mockFile, ?string $as = null): UploadedFile
{
    return new UploadedFile(database_path("mock-data/{$mockFile}"), $as ?? $mockFile, 'text/csv', null, true);
}

test('匯入頁顯示模擬資料提示、上傳表單與兩個通路', function () {
    $this->actingAs($this->support)
        ->get(route('admin.imports'))
        ->assertOk()
        ->assertSeeText('本系統沒有串接真的蝦皮、momo')
        ->assertSee('data-testid="import-form"', false)
        ->assertSeeText('蝦皮（模擬）')
        ->assertSeeText('momo（模擬）')
        ->assertSeeText('還沒有匯入紀錄');
});

test('上傳蝦皮模擬檔：建立訂單、留下匯入紀錄、回到匯入頁顯示結果', function () {
    $this->actingAs($this->support)
        ->post(route('admin.imports.store'), ['channel' => 'shopee', 'file' => importPageUpload('mock-shopee-orders.csv')])
        ->assertRedirect(route('admin.imports'));

    expect(Order::where('channel', 'shopee')->count())->toBe(5);

    $batch = ImportBatch::sole();
    expect($batch->only(['channel', 'filename', 'total', 'succeeded', 'failed', 'errors']))->toBe([
        'channel' => 'shopee',
        'filename' => 'mock-shopee-orders.csv',
        'total' => 5,
        'succeeded' => 5,
        'failed' => 0,
        'errors' => [],
    ]);

    $this->actingAs($this->support)
        ->get(route('admin.imports'))
        ->assertSeeText('蝦皮「mock-shopee-orders.csv」匯入完成：共 5 張訂單，成功 5 張，失敗 0 張。')
        ->assertSee('data-batch-id="'.$batch->id.'"', false);
});

test('有錯的檔案：紀錄成功、失敗筆數與錯誤明細，畫面列出每一則', function () {
    $this->actingAs($this->support)
        ->post(route('admin.imports.store'), ['channel' => 'shopee', 'file' => importPageUpload('mock-shopee-orders-with-errors.csv')]);

    $batch = ImportBatch::sole();
    expect([$batch->total, $batch->succeeded, $batch->failed])->toBe([4, 1, 3])
        ->and($batch->errors)->toHaveCount(3);

    $response = $this->actingAs($this->support)->get(route('admin.imports'))->assertOk();
    foreach ($batch->errors as $error) {
        $response->assertSeeText($error);
    }
});

test('上傳時的原始檔名寫進紀錄，不是伺服器上的暫存檔名', function () {
    $this->actingAs($this->support)
        ->post(route('admin.imports.store'), ['channel' => 'momo', 'file' => importPageUpload('mock-momo-orders.csv', '十二月momo.csv')]);

    expect(ImportBatch::sole()->only(['channel', 'filename', 'succeeded']))
        ->toBe(['channel' => 'momo', 'filename' => '十二月momo.csv', 'succeeded' => 5]);
});

test('選錯通路：整份檔案被拒，仍留下紀錄說明缺少的欄位', function () {
    $this->actingAs($this->support)
        ->post(route('admin.imports.store'), ['channel' => 'shopee', 'file' => importPageUpload('mock-momo-orders.csv')]);

    $batch = ImportBatch::sole();
    expect([$batch->total, $batch->succeeded, $batch->failed])->toBe([0, 0, 0])
        ->and($batch->errors[0])->toContain('請確認選擇的通路與檔案相符')
        ->and(Order::count())->toBe(0);
});

test('通路與檔案格式不合法時不匯入、不留紀錄', function (array $payload, string $field) {
    $this->actingAs($this->support)
        ->from(route('admin.imports'))
        ->post(route('admin.imports.store'), $payload)
        ->assertRedirect(route('admin.imports'))
        ->assertSessionHasErrors($field);

    expect(ImportBatch::count())->toBe(0)
        ->and(Order::count())->toBe(0);
})->with([
    '官網不是可匯入的通路' => fn () => [['channel' => 'website', 'file' => importPageUpload('mock-shopee-orders.csv')], 'channel'],
    '沒有選檔案' => fn () => [['channel' => 'shopee'], 'file'],
    '不是 CSV' => fn () => [['channel' => 'shopee', 'file' => UploadedFile::fake()->create('orders.xlsx', 10)], 'file'],
    '超過 2 MB' => fn () => [['channel' => 'shopee', 'file' => UploadedFile::fake()->create('orders.csv', 2049)], 'file'],
]);

test('沒有匯入權限的角色：看不到匯入頁，也不能直接送出上傳', function () {
    $warehouse = User::factory()->withRole(Role::WAREHOUSE)->create();

    $this->actingAs($warehouse)->get(route('admin.imports'))->assertForbidden();
    $this->actingAs($warehouse)
        ->post(route('admin.imports.store'), ['channel' => 'shopee', 'file' => importPageUpload('mock-shopee-orders.csv')])
        ->assertForbidden();

    expect(ImportBatch::count())->toBe(0)
        ->and(Order::count())->toBe(0);
});

test('匯入紀錄依時間由新到舊，每頁 20 筆', function () {
    foreach (range(1, 21) as $i) {
        ImportBatch::create([
            'channel' => 'momo', 'filename' => "batch-{$i}.csv", 'total' => 0, 'succeeded' => 0, 'failed' => 0, 'errors' => [],
            'created_at' => now()->subMinutes(30 - $i), 'updated_at' => now(),
        ]);
    }

    $html = $this->actingAs($this->support)->get(route('admin.imports'))->assertOk()->getContent();

    preg_match_all('/batch-(\d+)\.csv/', $html, $matches);
    expect($matches[1])->toHaveCount(20)
        ->and($matches[1][0])->toBe('21')
        ->and($matches[1])->not->toContain('1');
});
