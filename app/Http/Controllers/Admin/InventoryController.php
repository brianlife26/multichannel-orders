<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class InventoryController extends Controller
{
    /** 頁面下方列出最近幾筆庫存異動。 */
    private const RECENT_MOVEMENTS = 20;

    /**
     * 庫存頁：每個商品的庫存與門檻，加上最近的庫存異動。
     */
    public function index(): View
    {
        // 路由已掛 can:inventory.view；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('inventory.view');

        return view('admin.inventory.index', [
            'products' => Product::orderBy('sku')->paginate(20),
            'movements' => StockMovement::with(['product:id,sku,name', 'order:id,order_no'])
                ->latest()
                ->latest('id')
                ->limit(self::RECENT_MOVEMENTS)
                ->get(),
        ]);
    }
}
