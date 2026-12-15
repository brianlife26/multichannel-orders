{{-- 低庫存橫幅（MS7-T5）：由 layouts/admin.blade.php 引入，後台每一頁頂端都會出現。
     只給看得到庫存的人（inventory.view）；門檻含等於，和 Product::isLowStock() 一致。 --}}
@can('inventory.view')
    @php
        $lowStockProducts = app(\App\Services\Inventory\InventoryService::class)->lowStockProducts();
        $lowStockShown = $lowStockProducts->take(10);
    @endphp

    @if ($lowStockProducts->isNotEmpty())
        <div class="mb-4 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert" data-testid="low-stock-banner">
            <p class="font-medium">低庫存提醒：{{ $lowStockProducts->count() }} 項商品在門檻以下</p>
            <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                @foreach ($lowStockShown as $product)
                    <li data-product-id="{{ $product->id }}">
                        <span class="font-mono">{{ $product->sku }}</span>
                        {{ $product->name }}：剩 {{ $product->stock }}（門檻 {{ $product->low_stock_threshold }}）
                    </li>
                @endforeach
                @if ($lowStockProducts->count() > $lowStockShown->count())
                    <li>等另外 {{ $lowStockProducts->count() - $lowStockShown->count() }} 項</li>
                @endif
            </ul>
        </div>
    @endif
@endcan
