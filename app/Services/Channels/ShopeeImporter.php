<?php

namespace App\Services\Channels;

/**
 * 蝦皮（模擬）訂單匯入。欄位名稱比照 database/mock-data/mock-shopee-orders.csv；
 * 蝦皮訂單檔不提供買家信箱。
 */
class ShopeeImporter extends CsvChannelImporter
{
    protected const COLUMNS = [
        'channel_order_no' => '訂單編號',
        'recipient_name' => '收件者姓名',
        'recipient_phone' => '收件者電話',
        'recipient_email' => null,
        'sku' => '商品選項貨號',
        'quantity' => '數量',
        'unit_price' => '商品活動價格',
    ];

    public function channel(): string
    {
        return 'shopee';
    }
}
