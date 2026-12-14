<?php

namespace App\Services\Channels;

use App\Models\ImportBatch;

/**
 * 外部通路（蝦皮、momo）的訂單匯入。每個通路一個實作，把通路自己的檔案格式轉成統一的 Order。
 *
 * 本專案沒有串接真的蝦皮、momo，匯入的是 database/mock-data/ 裡的模擬訂單檔。
 */
interface ChannelImporter
{
    /** 通路代號，對應 Order::CHANNELS 的 key。 */
    public function channel(): string;

    /**
     * 匯入一個檔案；個別訂單失敗不影響其他訂單。結果寫成一筆 ImportBatch。
     *
     * @param  string|null  $filename  畫面上顯示的檔名（上傳時的原始檔名），預設取路徑的檔名
     */
    public function import(string $path, ?string $filename = null): ImportBatch;
}
