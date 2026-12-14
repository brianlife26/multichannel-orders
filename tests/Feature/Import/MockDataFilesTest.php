<?php

// 模擬訂單檔一律要看得出是假資料：檔名、每一列的資料來源、訂單號、聯絡資料都要標明模擬。

/** @return list<string> */
function mockDataCsvFiles(): array
{
    return glob(database_path('mock-data/*.csv')) ?: [];
}

/** @return list<array<string, string>> 以標題列為 key 的每一列 */
function mockDataRows(string $path): array
{
    $handle = fopen($path, 'r');
    $header = fgetcsv($handle, escape: '');
    $rows = [];

    while (($line = fgetcsv($handle, escape: '')) !== false) {
        if ($line === [null]) {
            continue; // 空白列
        }

        expect($line)->toHaveCount(count($header), basename($path).' 有一列欄位數和標題列不同');
        $rows[] = array_combine($header, $line);
    }

    fclose($handle);

    return $rows;
}

it('has mock order files for both channels', function () {
    $names = array_map('basename', mockDataCsvFiles());

    expect($names)->toContain('mock-shopee-orders.csv', 'mock-momo-orders.csv');
});

it('marks every mock file and row as mock data', function () {
    foreach (mockDataCsvFiles() as $path) {
        $name = basename($path);
        expect($name)->toStartWith('mock-');

        $rows = mockDataRows($path);
        expect($rows)->not->toBeEmpty("{$name} 沒有資料列");

        foreach ($rows as $row) {
            expect($row['資料來源'])->toContain('模擬資料');

            $orderNo = $row['訂單編號'] ?? $row['訂單號碼'];
            expect($orderNo)->toStartWith('MOCK-');

            $phone = $row['收件者電話'] ?? $row['收件人手機'];
            if ($phone !== '') {
                expect($phone)->toStartWith('0900-');
            }

            if (isset($row['收件人電子信箱'])) {
                expect($row['收件人電子信箱'])->toEndWith('@example.com');
            }
        }
    }
});
