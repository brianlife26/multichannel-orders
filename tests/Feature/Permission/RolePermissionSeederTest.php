<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function permissionKeysOf(string $role): array
{
    return Role::where('name', $role)->firstOrFail()
        ->permissions()->pluck('key')->sort()->values()->all();
}

test('seeder 建立三種角色與全部權限', function () {
    expect(Role::pluck('label', 'name')->all())->toEqual([
        'owner' => '老闆',
        'support' => '客服',
        'warehouse' => '倉管',
    ])->and(Permission::count())->toBe(count(RolePermissionSeeder::PERMISSIONS));
});

test('老闆擁有全部權限', function () {
    expect(permissionKeysOf(Role::OWNER))
        ->toEqual(collect(RolePermissionSeeder::PERMISSIONS)->keys()->sort()->values()->all());
});

test('客服與倉管只拿到各自的權限', function () {
    expect(permissionKeysOf(Role::SUPPORT))->toEqual([
        'inventory.view', 'notifications.view', 'orders.import',
        'orders.update', 'orders.view', 'payments.view',
    ])->and(permissionKeysOf(Role::WAREHOUSE))->toEqual([
        'inventory.update', 'inventory.view', 'orders.view', 'shipments.manage',
    ]);
});

test('seeder 重複執行不會產生重複資料', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(count(RolePermissionSeeder::PERMISSIONS))
        ->and(DB::table('permission_role')->count())->toBe(10 + 6 + 4);
});

test('使用者依角色判斷權限，沒有角色就沒有權限', function () {
    $support = User::factory()->withRole(Role::SUPPORT)->create();
    $noRole = User::factory()->create();

    expect($support->hasRole(Role::SUPPORT))->toBeTrue()
        ->and($support->hasPermission('orders.update'))->toBeTrue()
        ->and($support->hasPermission('inventory.update'))->toBeFalse()
        ->and($noRole->hasPermission('orders.view'))->toBeFalse();
});

test('role_id 不能從表單批次寫入', function () {
    $user = new User(['name' => 'x', 'email' => 'x@example.com', 'password' => 'secret', 'role_id' => 1]);

    expect($user->role_id)->toBeNull();
});
