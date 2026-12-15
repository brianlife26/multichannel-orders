<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Orders\WebsiteOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 官網下單頁。不需要登入；建單與扣庫存交給 WebsiteOrderService。
 */
class CheckoutController extends Controller
{
    /** 單一商品一次最多買幾件 */
    public const MAX_QUANTITY = 10;

    public function create(): View
    {
        return view('storefront.checkout', [
            'products' => Product::orderBy('id')->get(),
            'maxQuantity' => self::MAX_QUANTITY,
        ]);
    }

    public function store(Request $request, WebsiteOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:50'],
            'recipient_phone' => ['required', 'regex:/^09\d{8}$/'],
            'recipient_email' => ['required', 'email', 'max:255'],
            'quantities' => ['required', 'array'],
            // 數量欄清空時當作 0。
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
        ], [
            'recipient_phone.regex' => '手機號碼請填 09 開頭的 10 碼數字。',
        ], [
            'recipient_name' => '收件人姓名',
            'recipient_phone' => '手機號碼',
            'recipient_email' => 'Email',
            'quantities.*' => '數量',
        ]);

        $quantities = array_map('intval', $data['quantities']);
        $ids = array_keys(array_filter($quantities, fn (int $quantity) => $quantity > 0));

        if ($ids === []) {
            throw ValidationException::withMessages(['quantities' => '請至少選一件商品。']);
        }

        // 商品 id 是陣列的鍵，validate 擋不到；不認得的 id 一律退回，不默默略過。
        if (Product::whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['quantities' => '有商品已不存在，請重新整理頁面後再下單。']);
        }

        try {
            $order = $orders->place($data, $quantities);
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['quantities' => $e->getMessage()]);
        }

        // 訂單頁不需要登入，用簽章網址避免別人改網址看到別人的收件資料。
        return redirect(URL::signedRoute('storefront.orders.show', ['order' => $order->order_no]));
    }

    public function show(Order $order): View
    {
        abort_unless($order->channel === 'website', 404);

        return view('storefront.order', [
            'order' => $order->load('items.product'),
            'shipment' => Shipment::where('order_id', $order->id)->first(),
        ]);
    }
}
