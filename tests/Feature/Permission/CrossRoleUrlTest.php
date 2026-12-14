<?php

// 故事 3：客服知道倉管頁面的網址，直接在網址列輸入，後端也要擋下，不能只靠藏選單。
// 用 DemoUserSeeder 的 demo 帳號走真的登入流程，不用 actingAs。

use Database\Seeders\DemoUserSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed([RolePermissionSeeder::class, DemoUserSeeder::class]);
});

function loginAs(string $email): void
{
    test()->post('/login', ['email' => $email, 'password' => DemoUserSeeder::PASSWORD])
        ->assertRedirect(route('admin.dashboard'));
    test()->assertAuthenticated();
}

test('客服登入後直接打倉管的物流網址，回 403，看不到頁面內容', function () {
    loginAs('support@example.com');

    $this->get('/admin/shipments')
        ->assertForbidden()
        ->assertDontSee('此功能在後續里程碑完成');
});

test('倉管與老闆登入後打同一個物流網址，回 200', function (string $email) {
    loginAs($email);

    $this->get('/admin/shipments')->assertOk();
})->with(['warehouse@example.com', 'owner@example.com']);
