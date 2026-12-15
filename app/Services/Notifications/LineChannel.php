<?php

namespace App\Services\Notifications;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * LINE 管道：用 Messaging API 的 push message 推一則文字訊息給店家自己的 LINE。
 *
 * 收件人是 services.line.notify_to 設定的 user ID（店家加官方帳號好友後取得），不是客人。
 * 同步送出，逾時 10 秒；LINE 回非 2xx 就丟例外，由 Notifier 記成失敗。
 */
class LineChannel implements LowStockChannel, NotificationChannel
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
        $this->push($recipient, $this->message($order, $event));
    }

    public function lowStockRecipient(): ?string
    {
        return config('services.line.notify_to') ?: null;
    }

    public function sendLowStock(Product $product, ?Order $order, string $recipient): void
    {
        $lines = [
            '【'.config('app.name').'】'.Notifier::EVENTS['low_stock'],
            '商品：'.$product->sku.' '.$product->name,
            '剩餘庫存：'.$product->stock.'（門檻 '.$product->low_stock_threshold.'）',
        ];

        if ($order !== null) {
            $lines[] = '觸發訂單：'.$order->order_no.'（'.$order->channelLabel().'）';
        }

        $this->push($recipient, implode("\n", $lines));
    }

    private function push(string $recipient, string $text): void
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
                    ['type' => 'text', 'text' => $text],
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
            '收件人：'.self::maskName((string) $order->recipient_name),
        ]);
    }

    /**
     * 收件人姓名遮罩：LINE 訊息會留在手機和 LINE 伺服器上，不放完整姓名。
     * 保留第一個字和最後一個字，中間每個字換成「○」（王小明 → 王○明）；兩個字 → 王○；一個字 → ○。
     */
    public static function maskName(string $name): string
    {
        $name = trim($name);
        $length = mb_strlen($name);

        return match (true) {
            $length === 0 => '',
            $length === 1 => '○',
            $length === 2 => mb_substr($name, 0, 1).'○',
            default => mb_substr($name, 0, 1).str_repeat('○', $length - 2).mb_substr($name, -1),
        };
    }
}
