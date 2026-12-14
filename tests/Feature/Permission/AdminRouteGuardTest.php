<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
});

test('除了首頁，每條後台路由都掛了 can 權限檢查，而且是存在的權限代號', function () {
    $abilities = adminRouteAbilities();

    expect($abilities)->not->toBeEmpty();

    foreach ($abilities as $name => $ability) {
        expect($ability)->not->toBeNull("{$name} 沒有掛 can middleware")
            ->and(array_key_exists($ability, Permission::ALL))->toBeTrue("{$name} 的 can:{$ability} 不是已知權限");
    }
});

test('每個權限代號都註冊成 Gate，判斷結果和角色的權限一致', function (string $role) {
    $user = User::factory()->withRole($role)->create();
    $owned = $user->role->permissions->pluck('key')->all();

    foreach (array_keys(Permission::ALL) as $key) {
        expect(Gate::has($key))->toBeTrue("{$key} 沒有註冊 Gate")
            ->and(Gate::forUser($user)->allows($key))->toBe(in_array($key, $owned, true), "{$role} 的 {$key} 判斷錯誤");
    }
})->with([Role::OWNER, Role::SUPPORT, Role::WAREHOUSE]);

test('每個角色打每條後台路由：有權限 200，沒權限 403', function (string $role) {
    $user = User::factory()->withRole($role)->create();

    foreach (adminRouteAbilities(getOnly: true) as $name => $ability) {
        $expected = $user->hasPermission($ability) ? 200 : 403;

        $this->actingAs($user)->get(route($name))->assertStatus($expected);
    }
})->with([Role::OWNER, Role::SUPPORT, Role::WAREHOUSE]);

test('沒有角色的帳號只能進首頁，功能區全部 403', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();

    foreach (array_keys(adminRouteAbilities(getOnly: true)) as $name) {
        $this->actingAs($user)->get(route($name))->assertForbidden();
    }
});
