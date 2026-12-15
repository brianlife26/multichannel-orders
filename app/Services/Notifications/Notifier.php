<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\Order;
use InvalidArgumentException;
use Throwable;

/**
 * 通知：對每個管道同步送出，每個管道寫一筆 notification_logs（SDD 介面 Notifier::send）。
 *
 * 虛擬主機不能常駐程式，所以不用佇列，直接在請求裡送。一個管道失敗不影響其他管道，
 * 也不往外丟例外，避免通知出錯讓付款或出貨流程跟著失敗；失敗原因記在紀錄裡。
 */
class Notifier
{
    /** @var array<string, string> 事件代號 => 畫面顯示名稱 */
    public const EVENTS = [
        'payment_completed' => '付款完成',
        'shipped' => '已出貨',
    ];

    /** @var list<NotificationChannel> */
    private array $channels;

    /**
     * @param  list<NotificationChannel>|null  $channels  要送的管道；null 表示用預設管道。
     */
    public function __construct(?array $channels = null)
    {
        $this->channels = $channels ?? [app(MailChannel::class), app(LineChannel::class)];
    }

    /**
     * @return list<NotificationLog> 每個管道一筆
     */
    public function send(Order $order, string $event): array
    {
        if (! isset(self::EVENTS[$event])) {
            throw new InvalidArgumentException("未知的通知事件：{$event}");
        }

        $logs = [];

        foreach ($this->channels as $channel) {
            $logs[] = $this->sendVia($channel, $order, $event);
        }

        return $logs;
    }

    private function sendVia(NotificationChannel $channel, Order $order, string $event): NotificationLog
    {
        $recipient = null;

        try {
            $recipient = $channel->recipientFor($order);

            if ($recipient === null || $recipient === '') {
                return $this->log($channel, $order, $event, null, 'failed', '沒有收件人');
            }

            $channel->send($order, $event, $recipient);
        } catch (Throwable $e) {
            report($e);

            return $this->log($channel, $order, $event, $recipient, 'failed', $e->getMessage());
        }

        return $this->log($channel, $order, $event, $recipient, 'sent', null);
    }

    private function log(NotificationChannel $channel, Order $order, string $event, ?string $recipient, string $status, ?string $error): NotificationLog
    {
        return NotificationLog::create([
            'order_id' => $order->id,
            'channel' => $channel->name(),
            'recipient' => $recipient,
            'event' => $event,
            'status' => $status,
            'error' => $error === null ? null : mb_substr($error, 0, 1000),
            'sent_at' => $status === 'sent' ? now() : null,
        ]);
    }
}
