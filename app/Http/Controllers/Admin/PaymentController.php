<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PaymentController extends Controller
{
    /**
     * 金流紀錄列表：每次送綠界開的一筆紀錄，含付款通知結果。可依狀態篩選、依訂單編號查詢。
     */
    public function index(Request $request): View
    {
        // 路由已掛 can:payments.view；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('payments.view');

        $status = $request->query('status');
        $status = is_string($status) && array_key_exists($status, PaymentTransaction::STATUSES) ? $status : null;

        $orderNo = $request->query('order_no');
        $orderNo = is_string($orderNo) ? trim($orderNo) : '';

        $transactions = PaymentTransaction::query()
            ->with('order:id,order_no')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($orderNo !== '', fn ($query) => $query->whereHas(
                'order',
                fn ($order) => $order->where('order_no', $orderNo),
            ))
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.payments.index', [
            'transactions' => $transactions,
            'status' => $status,
            'orderNo' => $orderNo,
        ]);
    }
}
