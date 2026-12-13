<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * 三種角色與權限的預設資料。權限清單在 Permission::ALL，角色對照表在這裡，
 * 重複執行只會把資料庫對齊成這兩份表，不會產生重複資料。
 */
class RolePermissionSeeder extends Seeder
{

    /** @var array<string, array{label: string, permissions: list<string>|'*'}> */
    public const ROLES = [
        Role::OWNER => [
            'label' => '老闆',
            'permissions' => '*',
        ],
        Role::SUPPORT => [
            'label' => '客服',
            'permissions' => [
                'orders.view',
                'orders.update',
                'orders.import',
                'inventory.view',
                'payments.view',
                'notifications.view',
            ],
        ],
        Role::WAREHOUSE => [
            'label' => '倉管',
            'permissions' => [
                'orders.view',
                'inventory.view',
                'inventory.update',
                'shipments.manage',
            ],
        ],
    ];

    public function run(): void
    {
        foreach (Permission::ALL as $key => $description) {
            Permission::updateOrCreate(['key' => $key], ['description' => $description]);
        }

        $permissionIds = Permission::pluck('id', 'key');

        foreach (self::ROLES as $name => $definition) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $definition['label']]);

            $keys = $definition['permissions'] === '*'
                ? array_keys(Permission::ALL)
                : $definition['permissions'];

            $role->permissions()->sync($permissionIds->only($keys)->values());
        }
    }
}
