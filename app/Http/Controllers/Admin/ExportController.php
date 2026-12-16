<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Export\ErpExporter;
use App\Services\Reports\ReportPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ExportController extends Controller
{
    /**
     * ERP 匯出頁：選期間、按下載。預設本月 1 日到今天（台北時間）。
     */
    public function index(): View
    {
        // 路由已掛 can:exports.run；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('exports.run');

        return view('admin.exports.index', ['period' => ReportPeriod::currentMonth()]);
    }

    /**
     * 下載 CSV。沒帶期間時匯出本月；有帶但格式不對，回匯出頁顯示錯誤，不悄悄改匯別的期間。
     */
    public function download(Request $request, ErpExporter $exporter): Response|RedirectResponse
    {
        Gate::authorize('exports.run');

        $period = ReportPeriod::fromInput($request->input('from'), $request->input('to'));

        if ($period === null && ($request->filled('from') || $request->filled('to'))) {
            return redirect()->route('admin.exports')->withErrors(['period' => '期間格式不對，請重新選擇日期。']);
        }

        $period ??= ReportPeriod::currentMonth();

        return response($exporter->export($period), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$exporter->filename($period).'"',
        ]);
    }
}
