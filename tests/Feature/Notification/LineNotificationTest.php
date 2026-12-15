<?php

use App\Models\NotificationLog;
use App\Models\Order;
use App\Services\Notifications\LineChannel;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();

    config([
        'services.line.channel_access_token' => 'test-line-token',
        'services.line.notify_to' => 'U0123456789abcdef0123456789abcdef',
        'services.line.push_url' => 'https://api.line.me/v2/bot/message/push',
    ]);

    $this->order = Order::factory()->create([
        'order_no' => 'MO2612150000000301', 'channel' => 'website',
        'recipient_name' => '王小明', 'recipient_email' => 'buyer@example.com', 'total' => 1280,
    ]);
});

test('推播到 LINE Messaging API：Bearer token、收件人、文字內容，並寫一筆成功紀錄', function () {
    Http::fake(['api.line.me/*' => Http::response([], 200)]);

    (new Notifier([new LineChannel]))->send($this->order, 'payment_completed');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://api.line.me/v2/bot/message/push'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer test-line-token')
            && $request['to'] === 'U0123456789abcdef0123456789abcdef'
            && $request['messages'] === [[
                'type' => 'text',
                'text' => "【".config('app.name')."】付款完成\n訂單：MO2612150000000301（官網）\n金額：NT$ 1,280\n收件人：王○明",
            ]];
    });

    expect(NotificationLog::sole()->only(['channel', 'recipient', 'event', 'status', 'error']))->toBe([
        'channel' => 'line', 'recipient' => 'U0123456789abcdef0123456789abcdef',
        'event' => 'payment_completed', 'status' => 'sent', 'error' => null,
    ]);
});

test('LINE 訊息不含收件人完整姓名', function () {
    Http::fake(['api.line.me/*' => Http::response([], 200)]);

    foreach (['王小明', '歐陽小明', '林一'] as $name) {
        $this->order->update(['recipient_name' => $name]);
        (new Notifier([new LineChannel]))->send($this->order, 'shipped');
    }

    $texts = Http::recorded()->map(fn ($pair) => $pair[0]['messages'][0]['text'])->all();

    expect($texts)->toHaveCount(3);
    foreach (['王小明', '歐陽小明', '林一'] as $i => $name) {
        expect($texts[$i])->not->toContain($name);
    }
    expect($texts[0])->toEndWith('收件人：王○明')
        ->and($texts[1])->toEndWith('收件人：歐○○明')
        ->and($texts[2])->toEndWith('收件人：林○');
});

test('姓名遮罩：保留第一個字和最後一個字，中間換成○', function (string $name, string $masked) {
    expect(LineChannel::maskName($name))->toBe($masked);
})->with([
    ['王小明', '王○明'],
    ['林一', '林○'],
    ['歐陽小明', '歐○○明'],
    ['李', '○'],
    ['', ''],
    ['  王小明 ', '王○明'],
]);

test('LINE 回錯誤時記下 HTTP 狀態與 LINE 的錯誤訊息，不含 token', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Authentication failed. Confirm that the access token in the authorization header is valid.'], 401)]);

    (new Notifier([new LineChannel]))->send($this->order, 'shipped');

    $log = NotificationLog::sole();
    expect($log->status)->toBe('failed')
        ->and($log->error)->toBe('LINE 推播失敗（HTTP 401）：Authentication failed. Confirm that the access token in the authorization header is valid.')
        ->and($log->error)->not->toContain('test-line-token')
        ->and($log->sent_at)->toBeNull();
});

test('連不上 LINE 時記成失敗', function () {
    Http::fake(fn () => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out'));

    (new Notifier([new LineChannel]))->send($this->order, 'shipped');

    expect(NotificationLog::sole()->only(['status', 'error']))
        ->toBe(['status' => 'failed', 'error' => 'cURL error 28: Operation timed out']);
});

test('沒設定收件人 user ID 時不呼叫 LINE，記成「沒有收件人」', function () {
    config(['services.line.notify_to' => null]);

    (new Notifier([new LineChannel]))->send($this->order, 'payment_completed');

    Http::assertNothingSent();
    expect(NotificationLog::sole()->only(['channel', 'status', 'error']))
        ->toBe(['channel' => 'line', 'status' => 'failed', 'error' => '沒有收件人']);
});

test('沒設定 token 時不呼叫 LINE，記成失敗', function () {
    config(['services.line.channel_access_token' => null]);

    (new Notifier([new LineChannel]))->send($this->order, 'payment_completed');

    Http::assertNothingSent();
    expect(NotificationLog::sole()->error)->toBe('沒有設定 LINE Channel access token');
});

test('預設管道同時送 Email 與 LINE：LINE 失敗不影響 Email', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'server error'], 500)]);

    app(Notifier::class)->send($this->order, 'payment_completed');

    Mail::assertSentCount(1);
    expect(NotificationLog::orderBy('id')->pluck('status', 'channel')->all())
        ->toBe(['mail' => 'sent', 'line' => 'failed']);
});
