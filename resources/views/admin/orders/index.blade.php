@extends('layouts.admin')

@section('title', '訂單')

@section('content')
    <h1 class="text-lg font-semibold">訂單</h1>

    <form method="GET" action="{{ route('admin.orders') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm" data-testid="order-filters">
        <label class="flex flex-col gap-1">
            <span class="text-slate-600">通路</span>
            <select name="channel" class="rounded border border-slate-300 bg-white px-2 py-1">
                <option value="">全部通路</option>
                @foreach (\App\Models\Order::CHANNELS as $value => $label)
                    <option value="{{ $value }}" @selected($channel === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">訂單狀態</span>
            <select name="status" class="rounded border border-slate-300 bg-white px-2 py-1">
                <option value="">全部狀態</option>
                @foreach (\App\Models\Order::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">下單起日</span>
            <input type="date" name="from" value="{{ $period?->fromDate() }}" class="rounded border border-slate-300 bg-white px-2 py-1">
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">下單迄日</span>
            <input type="date" name="to" value="{{ $period?->toDate() }}" class="rounded border border-slate-300 bg-white px-2 py-1">
        </label>

        <button type="submit" class="rounded bg-sky-600 px-3 py-1.5 text-white hover:bg-sky-500">篩選</button>
        @if ($channel || $status || $period)
            <a href="{{ route('admin.orders') }}" class="py-1.5 text-sky-700 hover:underline">清除篩選</a>
        @endif
    </form>

    <p class="mt-4 text-sm text-slate-600" data-testid="order-count">共 {{ $orders->total() }} 筆</p>
    @if ($period)
        <p class="mt-1 text-xs text-slate-500" data-testid="order-period">
            下單期間 {{ $period->fromDate() }} 至 {{ $period->toDate() }}，依台北時間切日；下方「建立時間」欄仍是 UTC。
        </p>
    @endif

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="order-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">訂單編號</th>
                    <th class="px-3 py-2">通路</th>
                    <th class="px-3 py-2">通路訂單號</th>
                    <th class="px-3 py-2">收件人</th>
                    <th class="px-3 py-2 text-right">品項</th>
                    <th class="px-3 py-2 text-right">金額</th>
                    <th class="px-3 py-2">訂單狀態</th>
                    <th class="px-3 py-2">付款</th>
                    <th class="px-3 py-2">出貨</th>
                    <th class="px-3 py-2">建立時間</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($orders as $order)
                    <tr data-order-no="{{ $order->order_no }}">
                        <td class="px-3 py-2 font-mono">{{ $order->order_no }}</td>
                        <td class="px-3 py-2">{{ $order->channelLabel() }}</td>
                        <td class="px-3 py-2 font-mono text-slate-600">{{ $order->channel_order_no ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $order->recipient_name }}</td>
                        <td class="px-3 py-2 text-right">{{ $order->items_count }}</td>
                        <td class="px-3 py-2 text-right">NT$ {{ number_format($order->total) }}</td>
                        <td class="px-3 py-2">{{ $order->statusLabel() }}</td>
                        <td class="px-3 py-2">{{ \App\Models\Order::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status }}</td>
                        <td class="px-3 py-2">{{ \App\Models\Order::SHIPPING_STATUSES[$order->shipping_status] ?? $order->shipping_status }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $order->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="px-3 py-6 text-center text-slate-500">沒有符合條件的訂單</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
@endsection
