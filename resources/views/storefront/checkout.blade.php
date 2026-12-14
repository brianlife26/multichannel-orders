@extends('storefront.layout')

@section('title', '下單')

@section('content')
    @php
        // 給 Alpine 算小計用；真正的金額由後端依資料庫價格重算。
        $prices = $products->mapWithKeys(fn ($p) => [$p->id => $p->price]);
        $initial = $products->mapWithKeys(fn ($p) => [$p->id => (int) old("quantities.{$p->id}", 0)]);
    @endphp

    <form method="POST" action="{{ route('storefront.orders.store') }}"
          x-data="{ prices: @js($prices), qty: @js($initial),
                    get total() { return Object.keys(this.qty).reduce((sum, id) => sum + this.prices[id] * (Number(this.qty[id]) || 0), 0) } }"
          class="space-y-8">
        @csrf

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section>
            <h1 class="mb-4 text-xl font-semibold">選擇商品</h1>
            <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-slate-100 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-2">商品</th>
                            <th class="px-4 py-2 text-right">單價</th>
                            <th class="px-4 py-2 text-right">庫存</th>
                            <th class="px-4 py-2 text-right">數量</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr class="border-t border-slate-100">
                                <td class="px-4 py-2">
                                    {{ $product->name }}
                                    <span class="ml-1 text-xs text-slate-400">{{ $product->sku }}</span>
                                </td>
                                <td class="px-4 py-2 text-right">NT$ {{ number_format($product->price) }}</td>
                                <td class="px-4 py-2 text-right">
                                    @if ($product->stock > 0)
                                        {{ $product->stock }}
                                    @else
                                        <span class="text-red-600">已售完</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <label class="sr-only" for="qty-{{ $product->id }}">{{ $product->name }} 數量</label>
                                    <input id="qty-{{ $product->id }}" type="number" inputmode="numeric"
                                           name="quantities[{{ $product->id }}]" x-model.number="qty[{{ $product->id }}]"
                                           min="0" max="{{ min($maxQuantity, $product->stock) }}"
                                           value="{{ old("quantities.{$product->id}", 0) }}"
                                           @disabled($product->stock <= 0)
                                           class="w-20 rounded-md border border-slate-300 px-2 py-1 text-right focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 disabled:bg-slate-100">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-right text-base">
                合計 <span class="font-semibold">NT$ <span x-text="total.toLocaleString()">0</span></span>
            </p>
        </section>

        <section>
            <h2 class="mb-4 text-xl font-semibold">收件資料</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="block text-sm">
                    <span class="text-slate-600">收件人姓名</span>
                    <input type="text" name="recipient_name" value="{{ old('recipient_name') }}" required maxlength="50"
                           class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">手機號碼</span>
                    <input type="tel" name="recipient_phone" value="{{ old('recipient_phone') }}" required
                           pattern="09[0-9]{8}" placeholder="0912345678"
                           class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Email</span>
                    <input type="email" name="recipient_email" value="{{ old('recipient_email') }}" required
                           class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                </label>
            </div>
        </section>

        <div class="text-right">
            <button type="submit" :disabled="total === 0"
                    class="rounded-md bg-slate-800 px-6 py-2 text-white hover:bg-slate-700 disabled:cursor-not-allowed disabled:bg-slate-300">
                送出訂單
            </button>
        </div>
    </form>
@endsection
