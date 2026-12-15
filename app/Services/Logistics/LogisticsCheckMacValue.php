<?php

namespace App\Services\Logistics;

/**
 * 綠界國內物流的檢查碼，MD5。
 *
 * 算法和金流相同（去掉 CheckMacValue → 參數名稱不分大小寫排序 → 前後接上 HashKey、HashIV
 * → urlencode → 轉小寫 → 還原 .NET 不編碼的 7 個字元），只有最後的雜湊是 MD5 不是 SHA256。
 * 金流的 App\Services\Payment\CheckMacValue 寫死 SHA256，不在 MS6 可修改範圍，所以另寫一支。
 */
class LogisticsCheckMacValue
{
    /** urlencode 會編碼、但綠界（.NET）不編碼的字元，要還原回來 */
    private const DOTNET_UNESCAPED = [
        '%2d' => '-',
        '%5f' => '_',
        '%2e' => '.',
        '%21' => '!',
        '%2a' => '*',
        '%28' => '(',
        '%29' => ')',
    ];

    public function __construct(
        private readonly string $hashKey,
        private readonly string $hashIv,
    ) {}

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function generate(array $params): string
    {
        unset($params['CheckMacValue']);
        uksort($params, 'strcasecmp');

        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        $source = 'HashKey='.$this->hashKey.'&'.implode('&', $pairs).'&HashIV='.$this->hashIv;
        $encoded = strtr(strtolower(urlencode($source)), self::DOTNET_UNESCAPED);

        return strtoupper(md5($encoded));
    }

    /**
     * @param  array<string, scalar|null>  $params  含 CheckMacValue 的參數
     */
    public function verify(array $params): bool
    {
        $received = $params['CheckMacValue'] ?? null;

        if (! is_string($received) || $received === '') {
            return false;
        }

        return hash_equals($this->generate($params), strtoupper($received));
    }
}
