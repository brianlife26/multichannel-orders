{{-- 純文字信不跳脫 HTML，否則「&」會變成「&amp;」；HTML 版在 order-notification.blade.php，那邊照常跳脫。 --}}
{!! $order->recipient_name !!} 您好：

您的訂單狀態更新為「{!! $eventLabel !!}」。

訂單編號：{!! $order->order_no !!}
訂單金額：NT$ {{ number_format($order->total) }}

這封信由系統自動寄出，請勿直接回覆。｜{!! config('app.name') !!}
