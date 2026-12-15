<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Services\Notifications\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /** @var array<string, string> 管道代號 => 畫面顯示名稱 */
    public const CHANNELS = [
        'mail' => 'Email',
        'line' => 'LINE',
    ];

    /**
     * 通知紀錄列表：每次通知每個管道一筆，成功失敗都列。可依事件、管道、狀態篩選，依訂單編號查詢。
     */
    public function index(Request $request): View
    {
        // 路由已掛 can:notifications.view；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('notifications.view');

        $event = $this->allowed($request->query('event'), Notifier::EVENTS);
        $channel = $this->allowed($request->query('channel'), self::CHANNELS);
        $status = $this->allowed($request->query('status'), NotificationLog::STATUSES);

        $orderNo = $request->query('order_no');
        $orderNo = is_string($orderNo) ? trim($orderNo) : '';

        $logs = NotificationLog::query()
            ->with(['order:id,order_no', 'product:id,sku'])
            ->when($event, fn ($query) => $query->where('event', $event))
            ->when($channel, fn ($query) => $query->where('channel', $channel))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($orderNo !== '', fn ($query) => $query->whereHas(
                'order',
                fn ($order) => $order->where('order_no', $orderNo),
            ))
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.notifications.index', [
            'logs' => $logs,
            'event' => $event,
            'channel' => $channel,
            'status' => $status,
            'orderNo' => $orderNo,
        ]);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function allowed(mixed $value, array $options): ?string
    {
        return is_string($value) && array_key_exists($value, $options) ? $value : null;
    }
}
