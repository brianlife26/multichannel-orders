<?php

namespace App\Services\Notifications;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * LINE 管道：用 Messaging API 的 push message 推一則文字訊息給店家自己的 LINE。
 *
 * 收件人是 services.line.notify_to 設定的 user ID（店家加官方帳號好友後取得），不是客人。
 * 同步送出，逾時 10 秒；LINE 回非 2xx 就丟例外，由 Notifier 記成失敗。
 */
class LineChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'line';
    }

    public function recipientFor(Order $order): ?string
    {
        return config('services.line.notify_to') ?: null;
    }

    public function send(Order $order, string $event, string $recipient): void
    {
        $token = config('services.line.channel_access_token');

        if (! $token) {
            throw new RuntimeException('沒有設定 LINE Channel access token');
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(10)
            ->post(config('services.line.push_url'), [
                'to' => $recipient,
                'messages' => [
                    ['type' => 'text', 'text' => $this->message($order, $event)],
                ],
            ]);

        if (! $response->successful()) {
            // LINE 的錯誤格式是 {"message": "..."}；不把 token 寫進錯誤訊息。
            throw new RuntimeException('LINE 推播失敗（HTTP '.$response->status().'）：'.($response->json('message') ?? $response->body()));
        }
    }

    private function message(Order $order, string $event): string
    {
        return implode("\n", [
            '【'.config('app.name').'】'.(Notifier::EVENTS[$event] ?? $event),
            '訂單：'.$order->order_no.'（'.$order->channelLabel().'）',
            '金額：NT$ '.number_format($order->total),
            '收件人：'.$order->recipient_name,
        ]);
    }
}
