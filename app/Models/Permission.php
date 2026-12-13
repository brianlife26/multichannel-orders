<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['key', 'description'])]
class Permission extends Model
{
    /**
     * 全部權限代號與說明。每個代號在 AppServiceProvider 註冊成同名的 Gate，
     * seeder 依這份清單寫進資料庫。
     *
     * @var array<string, string>
     */
    public const ALL = [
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

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}
