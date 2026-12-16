@extends('layouts.admin')

@section('title', 'ERP 匯出')

@section('content')
    <h1 class="text-lg font-semibold">ERP 匯出</h1>

    @error('period')
        <p class="mt-3 rounded border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800" data-testid="export-error">{{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route('admin.exports.download') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm" data-testid="export-form">
        @csrf
        <label class="flex flex-col gap-1">
            <span class="text-slate-600">下單起日</span>
            <input type="date" name="from" value="{{ $period->fromDate() }}" class="rounded border border-slate-300 bg-white px-2 py-1">
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">下單迄日</span>
            <input type="date" name="to" value="{{ $period->toDate() }}" class="rounded border border-slate-300 bg-white px-2 py-1">
        </label>

        <button type="submit" class="rounded bg-sky-600 px-3 py-1.5 text-white hover:bg-sky-500">下載 CSV</button>
    </form>

    <ul class="mt-4 list-disc space-y-1 pl-5 text-xs text-slate-500">
        <li>依下單時間、台北時間切日，起迄日都含；已取消的訂單不匯出。</li>
        <li>一個訂單品項一列，訂單總額每列重複；欄位定義見專案的 docs/erp-export.md。</li>
        <li>UTF-8（含 BOM）、逗號分隔，Excel 可以直接打開。</li>
    </ul>
@endsection
