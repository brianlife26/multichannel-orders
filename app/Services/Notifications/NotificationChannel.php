<?php

namespace App\Services\Notifications;

use App\Models\Order;

/**
 * 一個通知管道（Email、LINE……）。Notifier 依序呼叫每個管道，成功失敗都由 Notifier 記錄。
 */
interface NotificationChannel
{
    /** 寫進 notification_logs.channel 的代號，例如 mail、line。 */
    public function name(): string;

    /** 這張訂單在這個管道要送給誰；找不到收件人回 null。 */
    public function recipientFor(Order $order): ?string;

    /**
     * 同步送出。送不出去就丟例外，例外訊息會記進 notification_logs.error。
     *
     * @param  string  $event  事件代號，見 Notifier::EVENTS
     */
    public function send(Order $order, string $event, string $recipient): void;
}
