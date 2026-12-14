@extends('layouts.admin')

@section('title', '金流紀錄')

@section('content')
    <h1 class="text-lg font-semibold">金流紀錄</h1>

    <form method="GET" action="{{ route('admin.payments') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm" data-testid="payment-filters">
        <label class="flex flex-col gap-1">
            <span class="text-slate-600">狀態</span>
            <select name="status" class="rounded border border-slate-300 bg-white px-2 py-1">
                <option value="">全部狀態</option>
                @foreach (\App\Models\PaymentTransaction::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">訂單編號</span>
            <input type="text" name="order_no" value="{{ $orderNo }}" class="rounded border border-slate-300 bg-white px-2 py-1 font-mono">
        </label>

        <button type="submit" class="rounded bg-sky-600 px-3 py-1.5 text-white hover:bg-sky-500">篩選</button>
        @if ($status || $orderNo !== '')
            <a href="{{ route('admin.payments') }}" class="py-1.5 text-sky-700 hover:underline">清除篩選</a>
        @endif
    </form>

    <p class="mt-4 text-sm text-slate-600">共 {{ $transactions->total() }} 筆</p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="payment-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">特店交易編號</th>
                    <th class="px-3 py-2">訂單編號</th>
                    <th class="px-3 py-2 text-right">金額</th>
                    <th class="px-3 py-2">狀態</th>
                    <th class="px-3 py-2">綠界交易編號</th>
                    <th class="px-3 py-2">付款方式</th>
                    <th class="px-3 py-2">綠界訊息</th>
                    <th class="px-3 py-2">收到通知</th>
                    <th class="px-3 py-2">建立時間</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($transactions as $transaction)
                    <tr data-merchant-trade-no="{{ $transaction->merchant_trade_no }}">
                        <td class="px-3 py-2 font-mono">{{ $transaction->merchant_trade_no }}</td>
                        <td class="px-3 py-2 font-mono">{{ $transaction->order?->order_no ?? '—' }}</td>
                        <td class="px-3 py-2 text-right">NT$ {{ number_format($transaction->amount) }}</td>
                        <td class="px-3 py-2">{{ $transaction->statusLabel() }}</td>
                        <td class="px-3 py-2 font-mono text-slate-600">{{ $transaction->trade_no ?? '—' }}</td>
                        {{-- 原始通知只挑看得懂的欄位顯示，檢查碼等其他欄位不放上畫面。 --}}
                        <td class="px-3 py-2">{{ $transaction->raw_payload['PaymentType'] ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $transaction->raw_payload['RtnMsg'] ?? '—' }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $transaction->received_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $transaction->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-3 py-6 text-center text-slate-500">沒有符合條件的金流紀錄</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $transactions->links() }}</div>
@endsection
