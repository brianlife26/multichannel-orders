@extends('layouts.admin')

@section('title', '報表')

@php
    // 數字連到訂單列表時帶同一個期間與通路，方便對數字。沒有 orders.view 的角色只看數字，不給連結。
    $orderLink = function (?string $channel, ?string $status = null) use ($period) {
        return route('admin.orders', array_filter([
            ...$period->query(),
            'channel' => $channel,
            'status' => $status,
        ]));
    };
@endphp

@section('content')
    <h1 class="text-lg font-semibold">報表</h1>

    <form method="GET" action="{{ route('admin.reports') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm" data-testid="report-filters">
        <label class="flex flex-col gap-1">
            <span class="text-slate-600">起日</span>
            <input type="date" name="from" value="{{ $period->fromDate() }}" class="rounded border border-slate-300 bg-white px-2 py-1">
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">迄日</span>
            <input type="date" name="to" value="{{ $period->toDate() }}" class="rounded border border-slate-300 bg-white px-2 py-1">
        </label>

        <button type="submit" class="rounded bg-sky-600 px-3 py-1.5 text-white hover:bg-sky-500">查詢</button>
    </form>

    @if ($invalidInput)
        <p class="mt-3 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800" data-testid="report-invalid-period">
            期間格式不對，改顯示本月。
        </p>
    @endif

    <p class="mt-4 text-sm text-slate-600" data-testid="report-period">
        期間：{{ $period->fromDate() }} 至 {{ $period->toDate() }}（依下單時間，台北時間切日，含頭含尾）
    </p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="report-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">通路</th>
                    <th class="px-3 py-2 text-right">訂單數</th>
                    <th class="px-3 py-2 text-right">銷售額</th>
                    <th class="px-3 py-2 text-right">已付款訂單</th>
                    <th class="px-3 py-2 text-right">已取消</th>
                    <th class="px-3 py-2 text-right">全部（含取消）</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($report['rows'] as $channel => $row)
                    <tr data-report-channel="{{ $channel }}">
                        <td class="px-3 py-2">{{ $row['label'] }}</td>
                        <td class="px-3 py-2 text-right font-medium" data-col="orders">{{ number_format($row['orders']) }}</td>
                        <td class="px-3 py-2 text-right font-medium" data-col="sales">NT$ {{ number_format($row['sales']) }}</td>
                        <td class="px-3 py-2 text-right" data-col="paid_orders">{{ number_format($row['paid_orders']) }}</td>
                        <td class="px-3 py-2 text-right" data-col="cancelled">
                            @if ($canViewOrders)
                                <a href="{{ $orderLink($channel, 'cancelled') }}" class="text-sky-700 hover:underline">{{ number_format($row['cancelled']) }}</a>
                            @else
                                {{ number_format($row['cancelled']) }}
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right" data-col="all_orders">
                            @if ($canViewOrders)
                                <a href="{{ $orderLink($channel) }}" class="text-sky-700 hover:underline">{{ number_format($row['all_orders']) }}</a>
                            @else
                                {{ number_format($row['all_orders']) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold">
                <tr data-report-channel="total">
                    <td class="px-3 py-2">合計</td>
                    <td class="px-3 py-2 text-right" data-col="orders">{{ number_format($report['total']['orders']) }}</td>
                    <td class="px-3 py-2 text-right" data-col="sales">NT$ {{ number_format($report['total']['sales']) }}</td>
                    <td class="px-3 py-2 text-right" data-col="paid_orders">{{ number_format($report['total']['paid_orders']) }}</td>
                    <td class="px-3 py-2 text-right" data-col="cancelled">
                        @if ($canViewOrders)
                            <a href="{{ $orderLink(null, 'cancelled') }}" class="text-sky-700 hover:underline">{{ number_format($report['total']['cancelled']) }}</a>
                        @else
                            {{ number_format($report['total']['cancelled']) }}
                        @endif
                    </td>
                    <td class="px-3 py-2 text-right" data-col="all_orders">
                        @if ($canViewOrders)
                            <a href="{{ $orderLink(null) }}" class="text-sky-700 hover:underline">{{ number_format($report['total']['all_orders']) }}</a>
                        @else
                            {{ number_format($report['total']['all_orders']) }}
                        @endif
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <ul class="mt-3 list-disc space-y-1 pl-5 text-xs text-slate-500">
        <li>訂單數：期間內下單的訂單，不含已取消。</li>
        <li>銷售額：訂單數裡已付款的訂單金額加總；未付款、付款失敗不算。</li>
        <li>訂單數 = 全部（含取消）－ 已取消。點數字可以到訂單列表看同一個期間的明細。</li>
    </ul>
@endsection
