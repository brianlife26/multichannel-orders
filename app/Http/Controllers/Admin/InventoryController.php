<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class InventoryController extends Controller
{
    /** 頁面下方列出最近幾筆庫存異動。 */
    private const RECENT_MOVEMENTS = 20;

    /** 一次最多補幾件，擋掉多打幾個零。 */
    public const MAX_RESTOCK = 9999;

    /** 表單編號用過之後記多久（小時）。 */
    private const FORM_TOKEN_HOURS = 24;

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
            'maxRestock' => self::MAX_RESTOCK,
            'formToken' => (string) Str::uuid(),
        ]);
    }

    /**
     * 補貨。連點兩下或重新整理會送出同一個表單編號，只有第一次會加庫存。
     */
    public function restock(Request $request, Product $product, InventoryService $inventory): RedirectResponse
    {
        Gate::authorize('inventory.update');

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_RESTOCK],
            'form_token' => ['required', 'uuid'],
        ], [
            'quantity.*' => '補貨數量請填 1 到 '.self::MAX_RESTOCK.' 的整數。',
            'form_token.*' => '表單已失效，請重新整理後再補貨。',
        ]);

        // 同一頁的每個商品共用一個表單編號，所以要加上商品 id 才不會互相擋。
        $key = "inventory-restock:{$product->id}:{$validated['form_token']}";

        // Cache::add 只有 key 不存在時才寫入並回 true；兩個請求同時進來也只有一個拿得到。
        if (! Cache::add($key, true, now()->addHours(self::FORM_TOKEN_HOURS))) {
            return redirect()->route('admin.inventory')
                ->with('inventory_error', "{$product->sku} 這張補貨表單已經送出過，沒有重複加庫存。");
        }

        try {
            $inventory->restock($product, (int) $validated['quantity']);
        } catch (Throwable $e) {
            // 沒有加成功就放掉編號，讓使用者可以重送。
            Cache::forget($key);

            throw $e;
        }

        return redirect()->route('admin.inventory')
            ->with('inventory_status', "{$product->sku} 已補貨 {$validated['quantity']} 件，目前庫存 {$product->fresh()->stock} 件。");
    }
}
