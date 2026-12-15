<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\Notifications\Notifier;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 訂單事件通知信（付款完成、已出貨）。同步寄出，不實作 ShouldQueue（SDD：通知同步送出、不用佇列）。
 */
class OrderNotificationMail extends Mailable
{
    public function __construct(
        public Order $order,
        public string $event,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '【'.config('app.name').'】訂單 '.$this->order->order_no.' '.$this->eventLabel(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.order-notification',
            text: 'mail.order-notification-text',
            with: ['eventLabel' => $this->eventLabel()],
        );
    }

    private function eventLabel(): string
    {
        return Notifier::EVENTS[$this->event] ?? $this->event;
    }
}
