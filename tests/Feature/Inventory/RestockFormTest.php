<?php

use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
    $this->product = Product::factory()->stock(3)->create(['sku' => 'LOW-1', 'low_stock_threshold' => 5]);
});

function restockAs(string $role, Product $product, mixed $quantity, ?string $token = null)
{
    return test()->actingAs(User::factory()->withRole($role)->create())
        ->from(route('admin.inventory'))
        ->post(route('admin.inventory.restock', $product), [
            'quantity' => $quantity,
            'form_token' => $token ?? (string) Str::uuid(),
        ]);
}

test('老闆和倉管可以補貨，低庫存橫幅跟著消失', function (string $role) {
    $user = User::factory()->withRole($role)->create();
    $this->actingAs($user)->get(route('admin.inventory'))->assertSee('low-stock-banner');

    restockAs($role, $this->product, 10)->assertRedirect(route('admin.inventory'));

    expect($this->product->fresh()->stock)->toBe(13)
        ->and(StockMovement::pluck('change')->all())->toBe([10]);
    $this->get(route('admin.inventory'))
        ->assertSee('LOW-1 已補貨 10 件，目前庫存 13 件。')
        ->assertDontSee('low-stock-banner');
})->with([Role::OWNER, Role::WAREHOUSE]);

test('客服看得到庫存、看不到補貨表單，直接送出回 403', function () {
    $support = User::factory()->withRole(Role::SUPPORT)->create();
    $url = route('admin.inventory.restock', $this->product);

    $this->actingAs($support)->get(route('admin.inventory'))->assertOk()
        ->assertSee('LOW-1')
        ->assertDontSee($url);
    restockAs(Role::SUPPORT, $this->product, 10)->assertForbidden();

    expect($this->product->fresh()->stock)->toBe(3)
        ->and(StockMovement::count())->toBe(0);

    // 對照組：倉管的頁面真的有這個網址，上面的「看不到」才有意義。
    $this->actingAs(User::factory()->withRole(Role::WAREHOUSE)->create())
        ->get(route('admin.inventory'))->assertSee($url);
});

test('同一張表單送兩次，只加一次庫存', function () {
    $token = (string) Str::uuid();

    restockAs(Role::WAREHOUSE, $this->product, 10, $token);
    restockAs(Role::WAREHOUSE, $this->product, 10, $token)
        ->assertRedirect(route('admin.inventory'))
        ->assertSessionHas('inventory_error');

    expect($this->product->fresh()->stock)->toBe(13)
        ->and(StockMovement::count())->toBe(1);
});

test('重新開頁面拿到新的表單編號，可以再補一次', function () {
    $this->actingAs(User::factory()->withRole(Role::WAREHOUSE)->create());

    foreach ([1, 2] as $_) {
        preg_match('/name="form_token" value="([^"]+)"/', $this->get(route('admin.inventory'))->getContent(), $token);
        $this->post(route('admin.inventory.restock', $this->product), ['quantity' => 10, 'form_token' => $token[1]])
            ->assertSessionHas('inventory_status');
    }

    expect($this->product->fresh()->stock)->toBe(23);
});

test('同一頁的不同商品共用表單編號，不會互相擋', function () {
    $other = Product::factory()->stock(1)->create();
    $token = (string) Str::uuid();

    restockAs(Role::WAREHOUSE, $this->product, 10, $token);
    restockAs(Role::WAREHOUSE, $other, 10, $token);

    expect($this->product->fresh()->stock)->toBe(13)
        ->and($other->fresh()->stock)->toBe(11);
});

test('數量不合法就擋下，庫存不變', function (mixed $quantity) {
    restockAs(Role::WAREHOUSE, $this->product, $quantity)
        ->assertRedirect(route('admin.inventory'))
        ->assertSessionHasErrors(['quantity' => '補貨數量請填 1 到 9999 的整數。']);

    expect($this->product->fresh()->stock)->toBe(3);
})->with(['沒填' => [''], '零' => [0], '負數' => [-1], '小數' => ['1.5'], '文字' => ['abc'], '超過上限' => [10000]]);

test('補貨途中出錯，同一張表單可以重送', function () {
    $token = (string) Str::uuid();
    $this->mock(InventoryService::class, function ($mock) {
        $mock->shouldReceive('restock')->once()->andThrow(new RuntimeException('資料庫斷線'));
        $mock->shouldReceive('lowStockProducts')->andReturn(Product::query()->whereRaw('0')->get());
    });
    $this->withoutExceptionHandling();
    expect(fn () => restockAs(Role::WAREHOUSE, $this->product, 10, $token))->toThrow(RuntimeException::class);

    $this->app->forgetInstance(InventoryService::class);
    restockAs(Role::WAREHOUSE, $this->product, 10, $token)->assertSessionHas('inventory_status');

    expect($this->product->fresh()->stock)->toBe(13);
});
