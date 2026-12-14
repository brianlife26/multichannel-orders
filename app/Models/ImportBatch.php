<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * 一次訂單匯入的紀錄：哪個通路、哪個檔案、成功與失敗幾筆、失敗原因。
 */
#[Fillable(['channel', 'filename', 'total', 'succeeded', 'failed', 'errors'])]
class ImportBatch extends Model
{
    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'succeeded' => 'integer',
            'failed' => 'integer',
            'errors' => 'array',
        ];
    }

    public function channelLabel(): string
    {
        return Order::CHANNELS[$this->channel] ?? $this->channel;
    }
}
