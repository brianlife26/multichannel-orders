<?php

use App\Mail\OrderNotificationMail;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Services\Notifications\MailChannel;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    // 本機 .env 填了 LINE 設定時，預設管道會推 LINE；這個檔只測 Email，先把 LINE 關掉。
    config(['services.line.notify_to' => null, 'services.line.channel_access_token' => null]);

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612150000000201', 'recipient_name' => '王小明 & <b>測試</b>',
        'recipient_email' => 'buyer@example.com', 'total' => 1280,
    ]);
});

test('預設管道包含 Email：寄給訂單收件人，並寫一筆成功紀錄', function () {
    app(Notifier::class)->send($this->order, 'payment_completed');

    Mail::assertSent(OrderNotificationMail::class, function (OrderNotificationMail $mail) {
        return $mail->hasTo('buyer@example.com')
            && $mail->order->is($this->order)
            && $mail->event === 'payment_completed';
    });
    Mail::assertSentCount(1);

    $log = NotificationLog::where('channel', 'mail')->sole();
    expect($log->recipient)->toBe('buyer@example.com')
        ->and($log->event)->toBe('payment_completed')
        ->and($log->status)->toBe('sent');
});

test('信件主旨與內容：訂單編號、事件、金額；HTML 版跳脫收件人姓名，純文字版不跳脫', function () {
    $mail = new OrderNotificationMail($this->order, 'shipped');

    $mail->assertHasSubject('【'.config('app.name').'】訂單 MO2612150000000201 已出貨');
    $mail->assertSeeInHtml('MO2612150000000201')
        ->assertSeeInHtml('已出貨')
        ->assertSeeInHtml('NT$ 1,280')
        ->assertSeeInHtml('王小明 &amp; &lt;b&gt;測試&lt;/b&gt;', false)
        ->assertDontSeeInHtml('<b>測試</b>', false);
    $mail->assertSeeInText('王小明 & <b>測試</b> 您好')
        ->assertSeeInText('訂單金額：NT$ 1,280');
});

test('訂單沒有 Email 時不寄信，記成「沒有收件人」', function () {
    $this->order->update(['recipient_email' => null]);

    (new Notifier([new MailChannel]))->send($this->order, 'payment_completed');

    Mail::assertNothingSent();
    expect(NotificationLog::sole()->only(['channel', 'status', 'error']))
        ->toBe(['channel' => 'mail', 'status' => 'failed', 'error' => '沒有收件人']);
});

test('寄信失敗時記下錯誤訊息', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection could not be established with host "mailpit:1025"'));

    (new Notifier([new MailChannel]))->send($this->order, 'shipped');

    $log = NotificationLog::sole();
    expect($log->status)->toBe('failed')
        ->and($log->recipient)->toBe('buyer@example.com')
        ->and($log->error)->toBe('Connection could not be established with host "mailpit:1025"');
});
