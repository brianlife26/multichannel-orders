<?php

namespace App\Services\Notifications;

use App\Mail\OrderNotificationMail;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;

/**
 * Email 管道：寄給訂單的收件人 Email。本機寄到 Mailpit（Sail 內建的收信測試工具）。
 */
class MailChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'mail';
    }

    public function recipientFor(Order $order): ?string
    {
        // 蝦皮、momo 匯入的訂單通常沒有 Email，回 null 讓 Notifier 記成「沒有收件人」。
        return $order->recipient_email ?: null;
    }

    public function send(Order $order, string $event, string $recipient): void
    {
        Mail::to($recipient)->send(new OrderNotificationMail($order, $event));
    }
}
