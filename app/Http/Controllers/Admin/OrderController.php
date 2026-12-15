<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Reports\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OrderController extends Controller
{
    /**
     * 統一訂單列表：三個通路的訂單在同一張表，可依通路、訂單狀態、下單期間篩選。
     */
    public function index(Request $request): View
    {
        // 路由已掛 can:orders.view；這裡再經 Policy，Controller 被別的路由重用時也擋得住。
        Gate::authorize('viewAny', Order::class);

        $channel = $this->filterValue($request, 'channel', Order::CHANNELS);
        $status = $this->filterValue($request, 'status', Order::STATUSES);
        // 期間跟報表頁共用 ReportPeriod（台北時間切日），報表點過來的筆數才會一樣。格式不對就當沒篩選。
        $period = ReportPeriod::fromInput($request->query('from'), $request->query('to'));

        $orders = Order::query()
            ->when($channel, fn ($query) => $query->where('channel', $channel))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($period, fn ($query) => $period->apply($query))
            ->withCount('items')
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'channel' => $channel,
            'status' => $status,
            'period' => $period,
        ]);
    }

    /**
     * 篩選值只接受已定義的代號；沒帶、空字串、陣列或不認得的值都當作沒篩選，不丟錯。
     *
     * @param  array<string, string>  $allowed
     */
    private function filterValue(Request $request, string $key, array $allowed): ?string
    {
        $value = $request->query($key);

        return is_string($value) && array_key_exists($value, $allowed) ? $value : null;
    }
}
