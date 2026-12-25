@extends('layouts.admin')

@section('title', '庫存')

@section('content')
    <h1 class="text-lg font-semibold">庫存</h1>
    <p class="mt-1 text-sm text-slate-600">官網、蝦皮、momo 共用這一份庫存。庫存等於或低於門檻時標示「低庫存」。</p>

    @if (session('inventory_status'))
        <div class="mt-4 rounded border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800" role="status">
            {{ session('inventory_status') }}
        </div>
    @endif

    @if (session('inventory_error') || $errors->any())
        <div class="mt-4 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
            {{ session('inventory_error') ?? $errors->first() }}
        </div>
    @endif

    <p class="mt-4 text-sm text-slate-600">共 {{ $products->total() }} 項商品</p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="inventory-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">SKU</th>
                    <th class="px-3 py-2">商品名稱</th>
                    <th class="px-3 py-2 text-right">庫存</th>
                    <th class="px-3 py-2 text-right">門檻</th>
                    <th class="px-3 py-2">狀態</th>
                    @can('inventory.update')
                        <th class="px-3 py-2">補貨</th>
                    @endcan
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($products as $product)
                    <tr data-sku="{{ $product->sku }}">
                        <td class="px-3 py-2 font-mono">{{ $product->sku }}</td>
                        <td class="px-3 py-2">{{ $product->name }}</td>
                        <td class="px-3 py-2 text-right" data-column="stock">{{ $product->stock }}</td>
                        <td class="px-3 py-2 text-right text-slate-600">{{ $product->low_stock_threshold }}</td>
                        <td class="px-3 py-2">
                            @if ($product->isLowStock())
                                <span class="rounded bg-amber-100 px-2 py-0.5 text-amber-900">低庫存</span>
                            @else
                                正常
                            @endif
                        </td>
                        @can('inventory.update')
                            <td class="px-3 py-2">
                                <form method="POST" action="{{ route('admin.inventory.restock', $product) }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="form_token" value="{{ $formToken }}">
                                    <input type="number" name="quantity" min="1" max="{{ $maxRestock }}" step="1" required
                                           aria-label="{{ $product->sku }} 補貨數量" class="w-24 rounded border border-slate-300 px-2 py-1">
                                    <button type="submit" class="rounded bg-sky-600 px-3 py-1 text-white hover:bg-sky-500">補貨</button>
                                </form>
                            </td>
                        @endcan
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-3 py-6 text-center text-slate-500">還沒有商品。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $products->links() }}</div>

    <h2 class="mt-6 font-semibold">最近的庫存異動</h2>
    <p class="mt-1 text-sm text-slate-600">最多列出 20 筆，新的在上面。</p>

    <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="min-w-full whitespace-nowrap text-sm" data-testid="movement-table">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">時間</th>
                    <th class="px-3 py-2">SKU</th>
                    <th class="px-3 py-2">商品名稱</th>
                    <th class="px-3 py-2 text-right">增減</th>
                    <th class="px-3 py-2">原因</th>
                    <th class="px-3 py-2">訂單編號</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($movements as $movement)
                    <tr data-movement-id="{{ $movement->id }}">
                        <td class="px-3 py-2 text-slate-600">{{ $movement->created_at->format('Y-m-d H:i') }}</td>
                        <td class="px-3 py-2 font-mono">{{ $movement->product->sku }}</td>
                        <td class="px-3 py-2">{{ $movement->product->name }}</td>
                        <td class="px-3 py-2 text-right">{{ sprintf('%+d', $movement->change) }}</td>
                        <td class="px-3 py-2">{{ $movement->reasonLabel() }}</td>
                        <td class="px-3 py-2 font-mono text-slate-600">{{ $movement->order?->order_no ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-3 py-6 text-center text-slate-500">還沒有庫存異動。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
