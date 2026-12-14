<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Models\Order;
use App\Services\Channels\ChannelImporter;
use App\Services\Channels\MomoImporter;
use App\Services\Channels\ShopeeImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    /** @var array<string, class-string<ChannelImporter>> 可匯入的通路 => 匯入實作 */
    public const IMPORTERS = [
        'shopee' => ShopeeImporter::class,
        'momo' => MomoImporter::class,
    ];

    /** 上傳上限 2 MB；模擬訂單檔只有幾 KB。 */
    private const MAX_KILOBYTES = 2048;

    /**
     * 匯入頁：上傳表單＋歷次匯入紀錄（成功、失敗筆數與錯誤明細）。
     */
    public function index(): View
    {
        // 路由已掛 can:orders.import；這裡再擋一次，Controller 被別的路由重用時也擋得住。
        Gate::authorize('orders.import');

        return view('admin.imports.index', [
            'channels' => array_intersect_key(Order::CHANNELS, self::IMPORTERS),
            'batches' => ImportBatch::latest()->latest('id')->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('orders.import');

        $validated = $request->validate([
            'channel' => ['required', 'string', Rule::in(array_keys(self::IMPORTERS))],
            'file' => ['required', 'file', 'extensions:csv', 'max:'.self::MAX_KILOBYTES],
        ], [], [
            'channel' => '通路',
            'file' => '訂單檔',
        ]);

        $file = $request->file('file');
        $importer = app(self::IMPORTERS[$validated['channel']]);

        $batch = $importer->import($file->getRealPath(), $file->getClientOriginalName());

        return redirect()->route('admin.imports')->with('imported_batch_id', $batch->id);
    }
}
