<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Product;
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
        'low_stock' => '低庫存',
    ];

    /** @var list<string> 跟訂單有關、走 send() 的事件；low_stock 走 notifyLowStock() */
    public const ORDER_EVENTS = ['payment_completed', 'shipped'];

    /** @var list<NotificationChannel> */
    private array $channels;

    /** @var list<LowStockChannel> */
    private array $lowStockChannels;

    /**
     * @param  list<NotificationChannel>|null  $channels  訂單通知要送的管道；null 表示用預設管道。
     * @param  list<LowStockChannel>|null  $lowStockChannels  低庫存提醒要送的管道；null 表示只送 LINE（給店家）。
     */
    public function __construct(?array $channels = null, ?array $lowStockChannels = null)
    {
        $this->channels = $channels ?? [app(MailChannel::class), app(LineChannel::class)];
        $this->lowStockChannels = $lowStockChannels ?? [app(LineChannel::class)];
    }

    /**
     * @return list<NotificationLog> 每個管道一筆
     */
    public function send(Order $order, string $event): array
    {
        if (! in_array($event, self::ORDER_EVENTS, true)) {
            throw new InvalidArgumentException("未知的通知事件：{$event}");
        }

        $logs = [];

        foreach ($this->channels as $channel) {
            $logs[] = $this->attempt(
                $channel->name(),
                fn () => $channel->recipientFor($order),
                fn (string $recipient) => $channel->send($order, $event, $recipient),
                ['order_id' => $order->id, 'event' => $event],
            );
        }

        return $logs;
    }

    /**
     * 低庫存提醒：一個商品一則，只送給店家。
     *
     * @param  Order|null  $order  讓庫存跌破門檻的那張訂單，記進 notification_logs.order_id
     * @return list<NotificationLog> 每個管道一筆
     */
    public function notifyLowStock(Product $product, ?Order $order = null): array
    {
        $logs = [];

        foreach ($this->lowStockChannels as $channel) {
            $logs[] = $this->attempt(
                $channel->name(),
                fn () => $channel->lowStockRecipient(),
                fn (string $recipient) => $channel->sendLowStock($product, $order, $recipient),
                ['order_id' => $order?->id, 'product_id' => $product->id, 'event' => 'low_stock'],
            );
        }

        return $logs;
    }

    /**
     * @param  callable(): ?string  $recipientFor
     * @param  callable(string): void  $send
     * @param  array<string, mixed>  $attributes  order_id、product_id、event
     */
    private function attempt(string $channel, callable $recipientFor, callable $send, array $attributes): NotificationLog
    {
        $recipient = null;

        try {
            $recipient = $recipientFor();

            if ($recipient === null || $recipient === '') {
                return $this->log($channel, $attributes, null, 'failed', '沒有收件人');
            }

            $send($recipient);
        } catch (Throwable $e) {
            report($e);

            return $this->log($channel, $attributes, $recipient, 'failed', $e->getMessage());
        }

        return $this->log($channel, $attributes, $recipient, 'sent', null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function log(string $channel, array $attributes, ?string $recipient, string $status, ?string $error): NotificationLog
    {
        return NotificationLog::create([
            ...$attributes,
            'channel' => $channel,
            'recipient' => $recipient,
            'status' => $status,
            'error' => $error === null ? null : mb_substr($error, 0, 1000),
            'sent_at' => $status === 'sent' ? now() : null,
        ]);
    }
}
