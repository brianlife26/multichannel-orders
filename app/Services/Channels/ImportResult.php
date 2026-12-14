<?php

namespace App\Services\Channels;

/**
 * 一次匯入的結果。筆數以「訂單」計算，不是檔案列數（一張訂單可能佔多列）。
 */
final class ImportResult
{
    /**
     * @param  list<string>  $errors  每筆失敗一行，寫明列號、通路訂單號與原因
     */
    public function __construct(
        public readonly int $total,
        public readonly int $succeeded,
        public readonly int $failed,
        public readonly array $errors,
    ) {}
}
