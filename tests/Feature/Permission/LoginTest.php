<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
});

test('登入頁可以打開', function () {
    $this->get('/login')->assertOk()->assertSee('登入');
});

test('沒登入打後台會被導到登入頁', function () {
    $this->get('/admin')->assertRedirect('/login');
});

test('三組 demo 帳號都能登入，並看到自己的角色', function (string $role) {
    $account = DemoUserSeeder::USERS[$role];

    $this->post('/login', ['email' => $account['email'], 'password' => DemoUserSeeder::PASSWORD])
        ->assertRedirect('/admin');

    $label = Role::where('name', $role)->value('label');
    $this->get('/admin')->assertOk()->assertSee($account['name'])->assertSee($label);
})->with([Role::OWNER, Role::SUPPORT, Role::WAREHOUSE]);

test('密碼錯誤不能登入，也不說是哪一個錯', function () {
    $this->from('/login')
        ->post('/login', ['email' => 'owner@example.com', 'password' => 'wrong'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => 'Email 或密碼錯誤。']);

    $this->assertGuest();
});

test('登入後會換新的 session id', function () {
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['email' => 'owner@example.com', 'password' => DemoUserSeeder::PASSWORD]);

    expect(session()->getId())->not->toBe($before);
});

test('已登入的人打開登入頁會被導回後台', function () {
    $this->actingAs(User::where('email', 'owner@example.com')->first())
        ->get('/login')
        ->assertRedirect('/admin');
});

test('登出後回到登入頁，後台進不去', function () {
    $this->actingAs(User::where('email', 'owner@example.com')->first())
        ->post('/logout')
        ->assertRedirect('/login');

    $this->assertGuest();
    $this->get('/admin')->assertRedirect('/login');
});

test('同一個帳號連續猜錯 5 次後，第 6 次被限流', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'wrong'])->assertRedirect();
    }

    $this->post('/login', ['email' => 'owner@example.com', 'password' => 'wrong'])->assertStatus(429);
});
