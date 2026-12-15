<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * 報表頁：依通路列出期間內的訂單數與銷售額。沒帶期間或期間格式不對時，看本月 1 日到今天。
     */
    public function index(Request $request, SalesReport $report): View
    {
        // 路由已掛 can:reports.view；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('reports.view');

        $period = ReportPeriod::fromInput($request->query('from'), $request->query('to'));
        $invalidInput = $period === null && ($request->filled('from') || $request->filled('to'));
        $period ??= ReportPeriod::currentMonth();

        return view('admin.reports.index', [
            'period' => $period,
            'invalidInput' => $invalidInput,
            'report' => $report->summarize($period),
            'canViewOrders' => Gate::allows('orders.view'),
        ]);
    }
}
