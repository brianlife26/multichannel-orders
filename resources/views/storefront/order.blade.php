@extends('storefront.layout')

@section('title', '訂單已成立')

@section('content')
    <div class="space-y-6">
        <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-green-800" role="status">
            訂單已成立，庫存已為你保留。訂單編號 <span class="font-mono font-semibold">{{ $order->order_no }}</span>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead class="bg-slate-100 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-2">商品</th>
                        <th class="px-4 py-2 text-right">單價</th>
                        <th class="px-4 py-2 text-right">數量</th>
                        <th class="px-4 py-2 text-right">小計</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-2">{{ $item->product->name }}</td>
                            <td class="px-4 py-2 text-right">NT$ {{ number_format($item->unit_price) }}</td>
                            <td class="px-4 py-2 text-right">{{ $item->quantity }}</td>
                            <td class="px-4 py-2 text-right">NT$ {{ number_format($item->subtotal()) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t border-slate-200 font-semibold">
                        <td class="px-4 py-2" colspan="3">合計</td>
                        <td class="px-4 py-2 text-right">NT$ {{ number_format($order->total) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <dl class="grid gap-2 text-sm sm:grid-cols-3">
            <div><dt class="text-slate-500">收件人</dt><dd>{{ $order->recipient_name }}</dd></div>
            <div><dt class="text-slate-500">手機</dt><dd>{{ $order->recipient_phone }}</dd></div>
            <div><dt class="text-slate-500">付款狀態</dt><dd>{{ \App\Models\Order::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status }}</dd></div>
        </dl>

        <section class="space-y-2 rounded-lg border border-slate-200 bg-white px-4 py-3" data-testid="cvs-store">
            <h2 class="font-semibold">超商取貨門市</h2>
            @if ($shipment)
                <p class="text-sm">
                    {{ $shipment->logisticsTypeLabel() }}
                    <span data-testid="cvs-store-name">{{ $shipment->store_name }}</span>
                    （門市代號 <span class="font-mono" data-testid="cvs-store-id">{{ $shipment->store_id }}</span>）
                </p>
            @else
                <p class="text-sm text-slate-500">還沒選擇取貨門市。</p>
            @endif

            @if (session('shipment_error'))
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    {{ session('shipment_error') }}
                </div>
            @endif

            @if (! $shipment?->logistics_no)
                <form method="POST" action="{{ URL::signedRoute('storefront.orders.cvs-store', ['order' => $order->order_no]) }}" class="space-y-1">
                    @csrf
                    <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-100">
                        {{ $shipment ? '重新選擇門市' : '選擇全家取貨門市' }}（綠界測試地圖）
                    </button>
                    <p class="text-xs text-slate-500">門市地圖是綠界的測試環境，只會出現固定的測試門市。</p>
                </form>
            @endif
        </section>

        @if (session('payment_error'))
            <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-red-800" role="alert">
                {{ session('payment_error') }}
            </div>
        @endif

        @if ($order->payment_status !== 'paid')
            <form method="POST" action="{{ URL::signedRoute('storefront.orders.pay', ['order' => $order->order_no]) }}" class="space-y-2">
                @csrf
                <button type="submit" class="rounded-md bg-slate-800 px-4 py-2 text-white hover:bg-slate-700">
                    前往綠界付款（測試環境）
                </button>
                <p class="text-xs text-slate-500">付款頁是綠界的測試環境，請用綠界公開的測試信用卡，不會真的扣款。</p>
            </form>
        @endif
    </div>
@endsection
