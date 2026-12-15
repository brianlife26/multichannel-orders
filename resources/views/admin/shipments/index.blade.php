@extends('layouts.admin')

@section('title', '物流')

@section('content')
    <h1 class="text-lg font-semibold">物流</h1>
    <p class="mt-1 text-sm text-slate-600">官網訂單選好超商門市後會出現在這裡。物流單建在綠界測試環境，不會真的出貨。</p>
    <p class="mt-1 text-sm text-amber-800">綠界測試環境不發物流狀態通知，建單後的狀態用標明「測試用」的按鈕推進，只改本機資料，不會通知綠界。</p>

    @if (session('shipment_status'))
        <div class="mt-4 rounded border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800" role="status">
            {{ session('shipment_status') }}
        </div>
    @endif

    @if (session('shipment_error'))
        <div class="mt-4 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
            {{ session('shipment_error') }}
        </div>
    @endif

    <p class="mt-4 text-sm text-slate-600">共 {{ $shipments->total() }} 筆</p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="shipment-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">訂單編號</th>
                    <th class="px-3 py-2">收件人</th>
                    <th class="px-3 py-2 text-right">金額</th>
                    <th class="px-3 py-2">取貨門市</th>
                    <th class="px-3 py-2">狀態</th>
                    <th class="px-3 py-2">綠界物流單號</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($shipments as $shipment)
                    <tr data-order-no="{{ $shipment->order->order_no }}">
                        <td class="px-3 py-2 font-mono">{{ $shipment->order->order_no }}</td>
                        <td class="px-3 py-2">{{ $shipment->order->recipient_name }}</td>
                        <td class="px-3 py-2 text-right">NT$ {{ number_format($shipment->order->total) }}</td>
                        <td class="px-3 py-2">{{ $shipment->logisticsTypeLabel() }} {{ $shipment->store_name }}（{{ $shipment->store_id }}）</td>
                        <td class="px-3 py-2">{{ $shipment->statusLabel() }}</td>
                        <td class="px-3 py-2 font-mono text-slate-600">{{ $shipment->logistics_no ?? '—' }}</td>
                        <td class="px-3 py-2">
                            @if ($shipment->logistics_no === null)
                                <form method="POST" action="{{ route('admin.shipments.ecpay-order', $shipment) }}">
                                    @csrf
                                    <button type="submit" class="rounded bg-sky-600 px-3 py-1 text-white hover:bg-sky-500">建立物流單（綠界測試環境）</button>
                                </form>
                            @elseif ($shipment->nextStatus() !== null)
                                <form method="POST" action="{{ route('admin.shipments.advance-status', $shipment) }}">
                                    @csrf
                                    <input type="hidden" name="from" value="{{ $shipment->status }}">
                                    <button type="submit" class="rounded border border-amber-400 bg-amber-50 px-3 py-1 text-amber-900 hover:bg-amber-100">【測試用】改為「{{ \App\Models\Shipment::STATUSES[$shipment->nextStatus()] }}」</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">還沒有訂單選好取貨門市。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $shipments->links() }}</div>
@endsection
