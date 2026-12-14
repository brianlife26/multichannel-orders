<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);
});

test('三個角色看到的選單不同', function (string $role, array $visible) {
    $user = User::factory()->withRole($role)->create();
    $all = ['訂單', '訂單匯入', '庫存', '物流', '金流紀錄', '通知紀錄', '報表', 'ERP 匯出'];

    $response = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();

    $html = $response->getContent();
    preg_match('/<ul[^>]*data-testid="admin-menu"[^>]*>(.*?)<\/ul>/s', $html, $menu);
    preg_match_all('/<a[^>]*>\s*(.*?)\s*<\/a>/s', $menu[1], $labels);

    expect(array_slice($labels[1], 1))->toEqual($visible)
        ->and(array_diff($all, $visible))->each(fn ($label) => $label->not->toBeIn($labels[1]));
})->with([
    '老闆' => [Role::OWNER, ['訂單', '訂單匯入', '庫存', '物流', '金流紀錄', '通知紀錄', '報表', 'ERP 匯出']],
    '客服' => [Role::SUPPORT, ['訂單', '訂單匯入', '庫存', '金流紀錄', '通知紀錄']],
    '倉管' => [Role::WAREHOUSE, ['訂單', '庫存', '物流']],
]);

test('選單連結剛好等於該角色打得開的後台路由，不多也不少', function (string $role) {
    $user = User::factory()->withRole($role)->create();

    $menuLinks = adminMenuLinks($this->actingAs($user)->get(route('admin.dashboard'))->getContent());

    $allowedRoutes = collect(adminRouteAbilities(getOnly: true))
        ->filter(fn ($ability) => $user->hasPermission($ability))
        ->keys()
        ->map(fn ($name) => route($name))
        ->prepend(route('admin.dashboard'))
        ->sort()->values()->all();

    expect(collect($menuLinks)->sort()->values()->all())->toEqual($allowedRoutes);
})->with([Role::OWNER, Role::SUPPORT, Role::WAREHOUSE]);

test('沒有角色的帳號選單只有後台首頁', function () {
    $user = User::factory()->create();

    $menuLinks = adminMenuLinks($this->actingAs($user)->get(route('admin.dashboard'))->getContent());

    expect($menuLinks)->toEqual([route('admin.dashboard')]);
});
