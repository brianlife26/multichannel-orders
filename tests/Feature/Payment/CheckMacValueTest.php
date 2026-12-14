<?php

use App\Services\Payment\CheckMacValue;

// 綠界公開測試特店的 HashKey、HashIV，與綠界文件的測試向量一起用。
const TEST_HASH_KEY = 'pwFHCqoQZGmho4w6';
const TEST_HASH_IV = 'EkRm7iFT261dpevs';

function checkMac(): CheckMacValue
{
    return new CheckMacValue(TEST_HASH_KEY, TEST_HASH_IV);
}

test('檢查碼符合綠界公開的測試向量', function (array $params, string $expected) {
    expect(checkMac()->generate($params))->toBe($expected);
})->with([
    'AIO 送單基線' => [[
        'MerchantID' => '3002607',
        'MerchantTradeNo' => 'Test1234567890',
        'MerchantTradeDate' => '2025/01/01 12:00:00',
        'PaymentType' => 'aio',
        'TotalAmount' => '100',
        'TradeDesc' => '測試',
        'ItemName' => '測試商品',
        'ReturnURL' => 'https://example.com/notify',
        'ChoosePayment' => 'ALL',
        'EncryptType' => '1',
    ], '291CBA324D31FB5A4BBBFDF2CFE5D32598524753AFD4959C3BF590C5B2F57FB2'],
    '撇號不還原' => [[
        'MerchantID' => '3002607',
        'ItemName' => "Tom's Shop",
        'TotalAmount' => '100',
    ], 'CF0A3D4901D99459D8641516EC57210700E8A5C9AB26B1D021301E9CB93EF78D'],
    '波浪號不還原' => [[
        'MerchantID' => '3002607',
        'ItemName' => 'Test~Product',
        'TotalAmount' => '200',
    ], 'CEEAE01D2F9A8E74D4AC0DCE7735B046D73F35A5EC99558A31A2EE03159DA1C9'],
    '空格編成加號' => [[
        'MerchantID' => '3002607',
        'ItemName' => 'My Test Product',
        'TotalAmount' => '300',
    ], '7712A5E6EDC3B57086063C88568084C66CE882A21D40E74DE5ACA3B478C6F316'],
    '付款通知' => [[
        'MerchantID' => '3002607',
        'MerchantTradeNo' => 'Test1234567890',
        'RtnCode' => '1',
        'RtnMsg' => 'Succeeded',
        'TradeNo' => '2301011234567890',
        'TradeAmt' => '100',
        'PaymentDate' => '2025/01/01 12:05:00',
        'PaymentType' => 'Credit_CreditCard',
        'TradeDate' => '2025/01/01 12:00:00',
        'SimulatePaid' => '0',
    ], '2AB536D86AFF8E1086744D59175040A32538C96B1C28C4135B551BD728E913B8'],
]);

test('! * ( ) 照 .NET 規則不編碼', function () {
    // 公開測試向量都沒有這四個字元；PHP urlencode 會把它們編碼，要還原回來。
    // 預期值照綠界文件的步驟手寫：編碼後轉小寫，! * ( ) 保持原樣。
    $encoded = 'hashkey%3dpwfhcqoqzgmho4w6%26itemname%3dmug(l)!*%26totalamount%3d100%26hashiv%3dekrm7ift261dpevs';

    expect(checkMac()->generate(['TotalAmount' => '100', 'ItemName' => 'Mug(L)!*']))
        ->toBe(strtoupper(hash('sha256', $encoded)));
});

test('參數順序與參數裡原有的 CheckMacValue 不影響結果', function () {
    $params = ['TotalAmount' => '100', 'ItemName' => "Tom's Shop", 'MerchantID' => '3002607'];

    expect(checkMac()->generate($params + ['CheckMacValue' => 'WHATEVER']))
        ->toBe('CF0A3D4901D99459D8641516EC57210700E8A5C9AB26B1D021301E9CB93EF78D');
});

test('驗證：正確檢查碼通過，大小寫不拘；竄改金額、缺檢查碼都不通過', function () {
    $params = ['MerchantID' => '3002607', 'ItemName' => 'Test~Product', 'TotalAmount' => '200'];
    $mac = 'CEEAE01D2F9A8E74D4AC0DCE7735B046D73F35A5EC99558A31A2EE03159DA1C9';

    expect(checkMac()->verify($params + ['CheckMacValue' => $mac]))->toBeTrue()
        ->and(checkMac()->verify($params + ['CheckMacValue' => strtolower($mac)]))->toBeTrue()
        ->and(checkMac()->verify(['TotalAmount' => '1'] + $params + ['CheckMacValue' => $mac]))->toBeFalse()
        ->and(checkMac()->verify($params))->toBeFalse()
        ->and(checkMac()->verify($params + ['CheckMacValue' => '']))->toBeFalse();
});

test('HashKey 不同算出的檢查碼不同', function () {
    $params = ['MerchantID' => '3002607', 'TotalAmount' => '100'];

    expect((new CheckMacValue('anotherKey123456', TEST_HASH_IV))->generate($params))
        ->not->toBe(checkMac()->generate($params));
});
