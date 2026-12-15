@extends('layouts.admin')

@section('title', '通知紀錄')

@section('content')
    <h1 class="text-lg font-semibold">通知紀錄</h1>

    <form method="GET" action="{{ route('admin.notifications') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm" data-testid="notification-filters">
        <label class="flex flex-col gap-1">
            <span class="text-slate-600">事件</span>
            <select name="event" class="rounded border border-slate-300 bg-white px-2 py-1">
                <option value="">全部事件</option>
                @foreach (\App\Services\Notifications\Notifier::EVENTS as $value => $label)
                    <option value="{{ $value }}" @selected($event === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">管道</span>
            <select name="channel" class="rounded border border-slate-300 bg-white px-2 py-1">
                <option value="">全部管道</option>
                @foreach (\App\Http\Controllers\Admin\NotificationController::CHANNELS as $value => $label)
                    <option value="{{ $value }}" @selected($channel === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">狀態</span>
            <select name="status" class="rounded border border-slate-300 bg-white px-2 py-1">
                <option value="">全部狀態</option>
                @foreach (\App\Models\NotificationLog::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">訂單編號</span>
            <input type="text" name="order_no" value="{{ $orderNo }}" class="rounded border border-slate-300 bg-white px-2 py-1 font-mono">
        </label>

        <button type="submit" class="rounded bg-sky-600 px-3 py-1.5 text-white hover:bg-sky-500">篩選</button>
        @if ($event || $channel || $status || $orderNo !== '')
            <a href="{{ route('admin.notifications') }}" class="py-1.5 text-sky-700 hover:underline">清除篩選</a>
        @endif
    </form>

    <p class="mt-4 text-sm text-slate-600">共 {{ $logs->total() }} 筆</p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="notification-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">時間</th>
                    <th class="px-3 py-2">訂單編號</th>
                    <th class="px-3 py-2">商品</th>
                    <th class="px-3 py-2">事件</th>
                    <th class="px-3 py-2">管道</th>
                    <th class="px-3 py-2">收件人</th>
                    <th class="px-3 py-2">狀態</th>
                    <th class="px-3 py-2">失敗原因</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($logs as $log)
                    <tr data-log-id="{{ $log->id }}">
                        <td class="px-3 py-2 text-slate-600">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                        <td class="px-3 py-2 font-mono">{{ $log->order?->order_no ?? '—' }}</td>
                        <td class="px-3 py-2 font-mono">{{ $log->product?->sku ?? '—' }}</td>
                        <td class="px-3 py-2">{{ \App\Services\Notifications\Notifier::EVENTS[$log->event] ?? $log->event }}</td>
                        <td class="px-3 py-2">{{ \App\Http\Controllers\Admin\NotificationController::CHANNELS[$log->channel] ?? $log->channel }}</td>
                        <td class="px-3 py-2 font-mono text-slate-600">{{ $log->recipient ?? '—' }}</td>
                        <td class="px-3 py-2 {{ $log->status === 'failed' ? 'text-red-700' : '' }}">{{ $log->statusLabel() }}</td>
                        <td class="max-w-md truncate px-3 py-2 text-slate-600" title="{{ $log->error }}">{{ $log->error ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-3 py-6 text-center text-slate-500">沒有符合條件的通知紀錄</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $logs->links() }}</div>
@endsection
