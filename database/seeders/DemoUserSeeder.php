<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * 三組 demo 帳號，一個角色一組。密碼是公開的 demo 用密碼，只能用在本機與 demo 站。
 */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'password';

    /** @var array<string, array{name: string, email: string}> 角色代號 => 帳號 */
    public const USERS = [
        Role::OWNER => ['name' => '王老闆', 'email' => 'owner@example.com'],
        Role::SUPPORT => ['name' => '陳客服', 'email' => 'support@example.com'],
        Role::WAREHOUSE => ['name' => '林倉管', 'email' => 'warehouse@example.com'],
    ];

    public function run(): void
    {
        $roleIds = Role::pluck('id', 'name');

        foreach (self::USERS as $role => $account) {
            $user = User::firstOrNew(['email' => $account['email']]);

            // role_id 不在 Fillable，用 forceFill 明確指定。
            $user->forceFill([
                'name' => $account['name'],
                'password' => self::PASSWORD,
                'role_id' => $roleIds[$role],
                'email_verified_at' => now(),
            ])->save();
        }
    }
}
