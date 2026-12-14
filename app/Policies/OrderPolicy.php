<?php

namespace App\Policies;

use App\Models\User;

/**
 * 訂單的權限判斷。和 AppServiceProvider 註冊的 Gate 同一套依據：使用者角色在資料庫裡擁有的權限。
 * Laravel 依命名慣例自動對應到 App\Models\Order，不用手動註冊。
 */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.view');
    }
}
