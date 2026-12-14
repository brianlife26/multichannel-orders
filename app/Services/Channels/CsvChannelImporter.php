<?php

namespace App\Services\Channels;

use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * CSV 訂單檔的共用匯入流程。各通路只需要宣告自己的欄位名稱。
 *
 * 檔案格式：第一列是標題，一列一個商品；同一張訂單有多個商品時，通路訂單號會重複出現在多列。
 *
 * 不重複匯入：
 * 1. 匯入前先查「通路＋通路訂單號」是否已有訂單，有就略過，不建單也不扣庫存。
 * 2. 兩個人同時匯入同一份檔案時，第 1 點的查詢可能兩邊都查不到；
 *    這時靠 orders 的唯一索引擋下後到的那一筆，整個交易回滾，庫存也不會被扣第二次。
 */
abstract class CsvChannelImporter implements ChannelImporter
{
    /**
     * 統一欄位 => 該通路 CSV 的標題文字。recipient_email 為 null 表示該通路不提供。
     *
     * @var array{channel_order_no: string, recipient_name: string, recipient_phone: string, recipient_email: ?string, sku: string, quantity: string, unit_price: string}
     */
    protected const COLUMNS = [];

    public function __construct(private readonly InventoryService $inventory) {}

    public function import(string $path, ?string $filename = null): ImportBatch
    {
        $filename ??= basename($path);
        $header = null;
        $missing = [];
        $orders = [];   // 通路訂單號 => 依檔案順序的 [列號, 統一欄位]

        $handle = fopen($path, 'r');
        $lineNo = 0;

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $lineNo++;

            if ($header === null) {
                $header = $this->normalizeHeader($line);
                $missing = array_diff(array_filter(static::COLUMNS), $header);

                if ($missing !== []) {
                    break;
                }

                continue;
            }

            if ($line === [null]) {
                continue; // 空白列
            }

            $row = $this->mapRow($header, $line);
            $orders[$row['channel_order_no']][] = [$lineNo, $row];
        }

        fclose($handle);

        if ($header === null) {
            return $this->record($filename, 0, 0, ['檔案是空的']);
        }

        if ($missing !== []) {
            return $this->record($filename, 0, 0, ['缺少欄位：'.implode('、', $missing).'，請確認選擇的通路與檔案相符']);
        }

        $succeeded = 0;
        $errors = [];

        foreach ($orders as $channelOrderNo => $rows) {
            $error = $this->importOrder((string) $channelOrderNo, $rows);

            if ($error === null) {
                $succeeded++;
            } else {
                $lines = implode('、', array_column($rows, 0));
                $label = $channelOrderNo === '' ? '（無訂單號）' : $channelOrderNo;
                $errors[] = "第 {$lines} 列（{$label}）：{$error}";
            }
        }

        return $this->record($filename, count($orders), $succeeded, $errors);
    }

    /**
     * 每次匯入都留一筆紀錄，整份檔案被拒（空檔、欄位不符）也一樣。
     *
     * @param  list<string>  $errors
     */
    private function record(string $filename, int $total, int $succeeded, array $errors): ImportBatch
    {
        return ImportBatch::create([
            'channel' => $this->channel(),
            'filename' => $filename,
            'total' => $total,
            'succeeded' => $succeeded,
            'failed' => $total - $succeeded,
            'errors' => $errors,
        ]);
    }

    /**
     * 建立一張訂單。成功回傳 null，失敗回傳原因；失敗時這張訂單什麼都不會留下。
     *
     * @param  list<array{0: int, 1: array<string, string>}>  $rows
     */
    private function importOrder(string $channelOrderNo, array $rows): ?string
    {
        $first = $rows[0][1];
        $error = $this->validate($channelOrderNo, $rows);

        if ($error !== null) {
            return $error;
        }

        if ($this->alreadyImported($channelOrderNo)) {
            return '這張訂單已經匯入過，略過不重複建立';
        }

        $products = Product::whereIn('sku', array_column(array_column($rows, 1), 'sku'))->get()->keyBy('sku');

        try {
            DB::transaction(function () use ($channelOrderNo, $rows, $first, $products) {
                $order = Order::create([
                    'order_no' => $this->newOrderNo(),
                    'channel' => $this->channel(),
                    'channel_order_no' => $channelOrderNo,
                    'status' => 'pending',
                    // 蝦皮、momo 由平台收款，匯入時就是已付款。
                    'payment_status' => 'paid',
                    'shipping_status' => 'pending',
                    'recipient_name' => $first['recipient_name'],
                    'recipient_phone' => $first['recipient_phone'],
                    'recipient_email' => $first['recipient_email'] ?: null,
                    'total' => 0,
                ]);

                $total = 0;

                foreach ($rows as [, $row]) {
                    // 單價用通路的成交價：平台活動價可能和本系統的商品價格不同。
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $products[$row['sku']]->id,
                        'quantity' => (int) $row['quantity'],
                        'unit_price' => (int) $row['unit_price'],
                    ]);

                    $total += (int) $row['quantity'] * (int) $row['unit_price'];
                }

                $order->update(['total' => $total]);

                // reserve() 沒有防重複呼叫；只有新建的訂單才會走到這裡，已匯入過的在上面就略過了。
                $this->inventory->reserve($order);
            });
        } catch (InsufficientStockException $e) {
            return $e->getMessage();
        } catch (UniqueConstraintViolationException) {
            return '這張訂單已經匯入過，略過不重複建立';
        }

        return null;
    }

    /**
     * @param  list<array{0: int, 1: array<string, string>}>  $rows
     */
    private function validate(string $channelOrderNo, array $rows): ?string
    {
        if ($channelOrderNo === '') {
            return '缺少通路訂單號';
        }

        $first = $rows[0][1];

        if ($first['recipient_name'] === '') {
            return '缺少收件人姓名';
        }

        if ($first['recipient_phone'] === '') {
            return '缺少收件人電話';
        }

        $skus = array_column(array_column($rows, 1), 'sku');
        $unknown = array_diff($skus, Product::whereIn('sku', $skus)->pluck('sku')->all());

        if ($unknown !== []) {
            return '找不到商品貨號 '.implode('、', array_unique($unknown));
        }

        foreach ($rows as [$lineNo, $row]) {
            if (! ctype_digit($row['quantity']) || (int) $row['quantity'] < 1) {
                return "第 {$lineNo} 列數量必須是 1 以上的整數";
            }

            if (! ctype_digit($row['unit_price'])) {
                return "第 {$lineNo} 列單價必須是 0 以上的整數";
            }
        }

        return null;
    }

    private function alreadyImported(string $channelOrderNo): bool
    {
        return Order::where('channel', $this->channel())
            ->where('channel_order_no', $channelOrderNo)
            ->exists();
    }

    /**
     * @param  list<string|null>  $line
     * @return list<string>
     */
    private function normalizeHeader(array $line): array
    {
        $header = array_map(fn ($cell) => trim((string) $cell), $line);
        // Excel 存的 UTF-8 CSV 開頭會有 BOM。
        $header[0] = preg_replace('/^\x{FEFF}/u', '', $header[0]);

        return $header;
    }

    /**
     * @param  list<string>  $header
     * @param  list<string|null>  $line
     * @return array<string, string> 統一欄位 => 值（已去掉前後空白）
     */
    private function mapRow(array $header, array $line): array
    {
        $cells = [];
        foreach ($header as $i => $name) {
            $cells[$name] = trim((string) ($line[$i] ?? ''));
        }

        $row = [];
        foreach (static::COLUMNS as $field => $column) {
            $row[$field] = $column === null ? '' : $cells[$column];
        }

        return $row;
    }

    /**
     * 與官網訂單相同的格式：MO＋年月日時分秒＋4 位亂數，共 18 碼。
     * 一次匯入多張訂單可能落在同一秒，所以先確認沒有重複。
     */
    private function newOrderNo(): string
    {
        do {
            $orderNo = 'MO'.now()->format('ymdHis').Str::padLeft((string) random_int(0, 9999), 4, '0');
        } while (Order::where('order_no', $orderNo)->exists());

        return $orderNo;
    }
}
