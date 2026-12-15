<?php

namespace App\Services\Reports;

use App\Models\Order;

/**
 * 依通路、期間的訂單與銷售報表。
 *
 * 口徑（使用者決定，見交接清單決策紀錄）：
 * - 期間看下單時間 created_at，台北時間切日（ReportPeriod）。
 * - 訂單數：期間內的訂單，已取消的不算。
 * - 銷售額：訂單數裡已付款（payment_status = paid）那些的 total 加總。
 * - 另外列出含取消的全部筆數與已取消筆數，方便跟訂單列表對數字。
 */
class SalesReport
{
    /**
     * @return array{
     *     rows: array<string, array{label: string, all_orders: int, cancelled: int, orders: int, paid_orders: int, sales: int}>,
     *     total: array{all_orders: int, cancelled: int, orders: int, paid_orders: int, sales: int}
     * }
     */
    public function summarize(ReportPeriod $period): array
    {
        $grouped = $period->apply(Order::query())
            ->selectRaw('channel')
            ->selectRaw('COUNT(*) AS all_orders')
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled")
            ->selectRaw("SUM(CASE WHEN status <> 'cancelled' AND payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_orders")
            ->selectRaw("SUM(CASE WHEN status <> 'cancelled' AND payment_status = 'paid' THEN total ELSE 0 END) AS sales")
            ->groupBy('channel')
            ->toBase()
            ->get()
            ->keyBy('channel');

        $rows = [];
        $total = ['all_orders' => 0, 'cancelled' => 0, 'orders' => 0, 'paid_orders' => 0, 'sales' => 0];

        // 三個通路都列，沒有訂單的通路顯示 0；資料裡若有不認得的通路代號也照列，不吞掉。
        $channels = array_unique([...array_keys(Order::CHANNELS), ...$grouped->keys()->all()]);

        foreach ($channels as $channel) {
            $row = $grouped->get($channel);
            $allOrders = (int) ($row->all_orders ?? 0);
            $cancelled = (int) ($row->cancelled ?? 0);

            $rows[$channel] = [
                'label' => Order::CHANNELS[$channel] ?? $channel,
                'all_orders' => $allOrders,
                'cancelled' => $cancelled,
                'orders' => $allOrders - $cancelled,
                'paid_orders' => (int) ($row->paid_orders ?? 0),
                'sales' => (int) ($row->sales ?? 0),
            ];

            foreach ($total as $key => $value) {
                $total[$key] = $value + $rows[$channel][$key];
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }
}
