<?php

use App\Models\NotificationLog;
use App\Models\Order;
use App\Services\Notifications\NotificationChannel;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * 測試用管道：記下收到的呼叫，可以設定收件人或讓它丟例外。
 */
class FakeNotificationChannel implements NotificationChannel
{
    /** @var list<array{order_id: int, event: string, recipient: string}> */
    public array $sent = [];

    public function __construct(
        private string $name,
        private ?string $recipient = 'someone@example.com',
        private ?string $failWith = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function recipientFor(Order $order): ?string
    {
        return $this->recipient;
    }

    public function send(Order $order, string $event, string $recipient): void
    {
        if ($this->failWith !== null) {
            throw new RuntimeException($this->failWith);
        }

        $this->sent[] = ['order_id' => $order->id, 'event' => $event, 'recipient' => $recipient];
    }
}

beforeEach(function () {
    // 通知核心本身不對外連線；真正的管道（Email、LINE）在各自的測試裡 fake。
    Http::preventStrayRequests();

    $this->order = Order::factory()->create(['order_no' => 'MO2612150000000101']);
});

test('每個管道送出一次，各寫一筆成功紀錄', function () {
    $mail = new FakeNotificationChannel('mail', 'buyer@example.com');
    $line = new FakeNotificationChannel('line', 'U0123456789abcdef');

    $logs = (new Notifier([$mail, $line]))->send($this->order, 'payment_completed');

    expect($logs)->toHaveCount(2)
        ->and($mail->sent)->toBe([['order_id' => $this->order->id, 'event' => 'payment_completed', 'recipient' => 'buyer@example.com']])
        ->and($line->sent)->toHaveCount(1);

    expect(NotificationLog::orderBy('id')->get(['order_id', 'channel', 'recipient', 'event', 'status', 'error'])->toArray())->toBe([
        ['order_id' => $this->order->id, 'channel' => 'mail', 'recipient' => 'buyer@example.com', 'event' => 'payment_completed', 'status' => 'sent', 'error' => null],
        ['order_id' => $this->order->id, 'channel' => 'line', 'recipient' => 'U0123456789abcdef', 'event' => 'payment_completed', 'status' => 'sent', 'error' => null],
    ]);
    expect(NotificationLog::whereNull('sent_at')->count())->toBe(0);
});

test('一個管道失敗時記下失敗原因，其他管道照送，且不往外丟例外', function () {
    $mail = new FakeNotificationChannel('mail', 'buyer@example.com', failWith: 'SMTP 連線逾時');
    $line = new FakeNotificationChannel('line', 'U0123456789abcdef');

    (new Notifier([$mail, $line]))->send($this->order, 'shipped');

    $failed = NotificationLog::where('channel', 'mail')->sole();
    expect($failed->status)->toBe('failed')
        ->and($failed->error)->toBe('SMTP 連線逾時')
        ->and($failed->recipient)->toBe('buyer@example.com')
        ->and($failed->sent_at)->toBeNull();

    expect(NotificationLog::where('channel', 'line')->sole()->status)->toBe('sent')
        ->and($line->sent)->toHaveCount(1);
});

test('沒有收件人時不送出，記成失敗', function () {
    $mail = new FakeNotificationChannel('mail', recipient: null);

    (new Notifier([$mail]))->send($this->order, 'payment_completed');

    expect($mail->sent)->toBe([]);

    $log = NotificationLog::sole();
    expect($log->status)->toBe('failed')
        ->and($log->error)->toBe('沒有收件人')
        ->and($log->recipient)->toBeNull();
});

test('未知的事件代號直接拒絕，不寫紀錄', function () {
    $mail = new FakeNotificationChannel('mail');

    expect(fn () => (new Notifier([$mail]))->send($this->order, 'refunded'))
        ->toThrow(InvalidArgumentException::class, '未知的通知事件：refunded');

    expect($mail->sent)->toBe([])
        ->and(NotificationLog::count())->toBe(0);
});

test('通知紀錄的狀態有中文名稱', function () {
    (new Notifier([new FakeNotificationChannel('mail')]))->send($this->order, 'shipped');

    expect(NotificationLog::sole()->statusLabel())->toBe('已送出')
        ->and(NotificationLog::sole()->order->is($this->order))->toBeTrue();
});
