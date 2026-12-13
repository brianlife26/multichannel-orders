<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * 三種角色與權限的預設資料。這裡的對照表是角色權限的唯一來源，
 * 重複執行只會把資料庫對齊成這份表，不會產生重複資料。
 */
class RolePermissionSeeder extends Seeder
{
    /** @var array<string, string> 權限代號 => 說明 */
    public const PERMISSIONS = [
        'orders.view' => '查看訂單列表與明細',
        'orders.update' => '修改訂單狀態與收件資料',
        'orders.import' => '匯入蝦皮、momo 模擬訂單',
        'inventory.view' => '查看庫存',
        'inventory.update' => '調整庫存',
        'shipments.manage' => '建立物流單、更新物流狀態',
        'payments.view' => '查看金流紀錄',
        'notifications.view' => '查看通知紀錄',
        'reports.view' => '查看報表',
        'exports.run' => '匯出 ERP 檔案',
    ];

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
        foreach (self::PERMISSIONS as $key => $description) {
            Permission::updateOrCreate(['key' => $key], ['description' => $description]);
        }

        $permissionIds = Permission::pluck('id', 'key');

        foreach (self::ROLES as $name => $definition) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $definition['label']]);

            $keys = $definition['permissions'] === '*'
                ? array_keys(self::PERMISSIONS)
                : $definition['permissions'];

            $role->permissions()->sync($permissionIds->only($keys)->values());
        }
    }
}
