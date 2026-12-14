@extends('layouts.admin')

@section('title', '訂單匯入')

@section('content')
    <h1 class="text-lg font-semibold">訂單匯入</h1>

    <p class="mt-2 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" data-testid="mock-notice">
        本系統沒有串接真的蝦皮、momo。這裡匯入的是模擬訂單檔（範例在專案的 <code>database/mock-data/</code>），全部是假資料。
    </p>

    @php($importedBatch = session('imported_batch_id') ? $batches->firstWhere('id', session('imported_batch_id')) : null)
    @if ($importedBatch)
        <div @class([
                'mt-4 rounded border px-3 py-2 text-sm',
                'border-emerald-300 bg-emerald-50 text-emerald-900' => $importedBatch->failed === 0 && $importedBatch->total > 0,
                'border-rose-300 bg-rose-50 text-rose-900' => $importedBatch->failed > 0 || $importedBatch->total === 0,
             ]) role="status" data-testid="import-result">
            {{ $importedBatch->channelLabel() }}「{{ $importedBatch->filename }}」匯入完成：共 {{ $importedBatch->total }} 張訂單，成功 {{ $importedBatch->succeeded }} 張，失敗 {{ $importedBatch->failed }} 張。
            @if ($importedBatch->errors !== [])
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($importedBatch->errors as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('admin.imports.store') }}" enctype="multipart/form-data"
          class="mt-4 flex flex-wrap items-end gap-3 rounded border border-slate-200 bg-white p-4 text-sm" data-testid="import-form">
        @csrf
        <label class="flex flex-col gap-1">
            <span class="text-slate-600">通路</span>
            <select name="channel" class="rounded border border-slate-300 bg-white px-2 py-1" required>
                @foreach ($channels as $value => $label)
                    <option value="{{ $value }}" @selected(old('channel') === $value)>{{ $label }}（模擬）</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1">
            <span class="text-slate-600">訂單檔（CSV）</span>
            <input type="file" name="file" accept=".csv" class="text-sm" required>
        </label>

        <button type="submit" class="rounded bg-sky-600 px-3 py-1.5 text-white hover:bg-sky-500">匯入</button>
    </form>

    @if ($errors->any())
        <ul class="mt-2 list-disc pl-5 text-sm text-rose-700" data-testid="import-validation-errors">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <h2 class="mt-6 font-semibold">匯入紀錄</h2>
    <p class="mt-1 text-sm text-slate-600">共 {{ $batches->total() }} 筆。同一通路的同一張訂單只會建立一次，重複匯入的會列在失敗明細。</p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full text-sm" data-testid="import-batch-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="whitespace-nowrap px-3 py-2">匯入時間</th>
                    <th class="whitespace-nowrap px-3 py-2">通路</th>
                    <th class="whitespace-nowrap px-3 py-2">檔名</th>
                    <th class="whitespace-nowrap px-3 py-2 text-right">訂單數</th>
                    <th class="whitespace-nowrap px-3 py-2 text-right">成功</th>
                    <th class="whitespace-nowrap px-3 py-2 text-right">失敗</th>
                    <th class="px-3 py-2">錯誤明細</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($batches as $batch)
                    <tr class="align-top" data-batch-id="{{ $batch->id }}">
                        <td class="whitespace-nowrap px-3 py-2 text-slate-600">{{ $batch->created_at->format('Y-m-d H:i:s') }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $batch->channelLabel() }}</td>
                        <td class="px-3 py-2 font-mono">{{ $batch->filename }}</td>
                        <td class="px-3 py-2 text-right">{{ $batch->total }}</td>
                        <td class="px-3 py-2 text-right">{{ $batch->succeeded }}</td>
                        <td @class(['px-3 py-2 text-right', 'font-semibold text-rose-700' => $batch->failed > 0])>{{ $batch->failed }}</td>
                        <td class="px-3 py-2">
                            @if ($batch->errors === [])
                                <span class="text-slate-400">—</span>
                            @else
                                <details>
                                    <summary class="cursor-pointer text-sky-700">{{ count($batch->errors) }} 則</summary>
                                    <ul class="mt-1 list-disc pl-5 text-slate-700">
                                        @foreach ($batch->errors as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">還沒有匯入紀錄</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $batches->links() }}</div>
@endsection
