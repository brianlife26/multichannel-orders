<?php

namespace App\Services\Notifications;

use App\Models\Order;
use App\Models\Product;

/**
 * 能送低庫存提醒的管道。低庫存提醒是給店家看的，不是給客人，所以和訂單通知分開一個介面。
 * 目前只有 LINE（推給店家自己）實作。
 */
interface LowStockChannel
{
    /** 寫進 notification_logs.channel 的代號，例如 line。 */
    public function name(): string;

    /** 低庫存提醒要送給誰；沒設定回 null。 */
    public function lowStockRecipient(): ?string;

    /**
     * 同步送出。送不出去就丟例外，例外訊息會記進 notification_logs.error。
     *
     * @param  Order|null  $order  讓庫存跌破門檻的那張訂單
     */
    public function sendLowStock(Product $product, ?Order $order, string $recipient): void;
}
