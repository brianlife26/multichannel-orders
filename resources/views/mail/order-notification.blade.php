<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <title>訂單 {{ $order->order_no }} {{ $eventLabel }}</title>
</head>
<body style="font-family: sans-serif; color: #1f2937; line-height: 1.6;">
    <p>{{ $order->recipient_name }} 您好：</p>

    <p>您的訂單狀態更新為「<strong>{{ $eventLabel }}</strong>」。</p>

    <table style="border-collapse: collapse;">
        <tr>
            <th style="text-align: left; padding: 4px 12px 4px 0;">訂單編號</th>
            <td style="padding: 4px 0;">{{ $order->order_no }}</td>
        </tr>
        <tr>
            <th style="text-align: left; padding: 4px 12px 4px 0;">訂單金額</th>
            <td style="padding: 4px 0;">NT$ {{ number_format($order->total) }}</td>
        </tr>
    </table>

    <p style="color: #6b7280; font-size: 12px;">這封信由系統自動寄出，請勿直接回覆。｜{{ config('app.name') }}</p>
</body>
</html>
