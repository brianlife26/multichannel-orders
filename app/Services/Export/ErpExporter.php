<?php

namespace App\Services\Export;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Reports\ReportPeriod;
use Generator;

/**
 * 把一段期間的訂單匯出成 ERP 匯入用的 CSV。欄位定義、格式與口徑寫在 docs/erp-export.md，
 * 改這裡的欄位或格式時兩邊要一起改（tests/Feature/Export 會比對文件裡的欄位表）。
 *
 * - 一個訂單品項一列；沒有品項的訂單也出一列，品項欄位留空，不讓訂單在匯出裡消失。
 * - 期間跟報表一樣看下單時間，台北時間切日（ReportPeriod）。已取消的訂單不匯出。
 */
class ErpExporter
{
    /** @var list<string> 欄位順序就是 CSV 的欄位順序 */
    public const HEADERS = [
        '訂單編號', '通路', '通路訂單號', '下單日期', '訂單狀態', '付款狀態',
        'SKU', '品名', '數量', '單價', '小計', '訂單總額',
    ];

    /** UTF-8 BOM：讓 Excel 直接打開不會亂碼。 */
    public const BOM = "\xEF\xBB\xBF";

    public function export(ReportPeriod $period): string
    {
        $handle = fopen('php://temp', 'r+');

        fwrite($handle, self::BOM);
        $this->writeRow($handle, self::HEADERS);

        foreach ($this->rows($period) as $row) {
            $this->writeRow($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    public function filename(ReportPeriod $period): string
    {
        return sprintf('erp-orders-%s-%s.csv', $period->from->format('Ymd'), $period->to->format('Ymd'));
    }

    /**
     * 依下單時間、訂單 id 排序；同一張訂單的品項依品項 id 排序。
     *
     * @return Generator<int, list<string|int>>
     */
    public function rows(ReportPeriod $period): Generator
    {
        $orders = $period->apply(Order::query())
            ->where('status', '<>', 'cancelled')
            ->with(['items' => fn ($query) => $query->orderBy('id'), 'items.product:id,sku,name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->lazy(200);

        foreach ($orders as $order) {
            if ($order->items->isEmpty()) {
                yield $this->row($order, null);

                continue;
            }

            foreach ($order->items as $item) {
                yield $this->row($order, $item);
            }
        }
    }

    /** @return list<string|int> */
    private function row(Order $order, ?OrderItem $item): array
    {
        return [
            $this->text($order->order_no),
            $order->channel,
            $this->text($order->channel_order_no ?? ''),
            $order->created_at->setTimezone(ReportPeriod::TIMEZONE)->format('Y-m-d'),
            $order->status,
            $order->payment_status,
            $this->text($item?->product->sku ?? ''),
            $this->text($item?->product->name ?? ''),
            $item?->quantity ?? '',
            $item?->unit_price ?? '',
            $item ? $item->subtotal() : '',
            $order->total,
        ];
    }

    /**
     * 文字欄位開頭是 = + - @ 或 Tab、CR 時前面補一個單引號，避免用試算表打開時被當成公式執行
     * （CSV 注入）。品名、通路訂單號來自匯入檔，內容不是我們能控制的。
     */
    private function text(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    /** @param  list<string|int>  $row */
    private function writeRow($handle, array $row): void
    {
        fputcsv($handle, $row, ',', '"', '', "\r\n");
    }
}
