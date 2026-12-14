<?php

namespace App\Services\Channels;

/**
 * momo（模擬）訂單匯入。欄位名稱比照 database/mock-data/mock-momo-orders.csv。
 */
class MomoImporter extends CsvChannelImporter
{
    protected const COLUMNS = [
        'channel_order_no' => '訂單號碼',
        'recipient_name' => '收件人',
        'recipient_phone' => '收件人手機',
        'recipient_email' => '收件人電子信箱',
        'sku' => '品號',
        'quantity' => '訂購數量',
        'unit_price' => '售價',
    ];

    public function channel(): string
    {
        return 'momo';
    }
}
