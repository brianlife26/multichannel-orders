<?php

use Illuminate\Support\Facades\DB;

// 防呆：測試必須跑在 MySQL 的 testing 資料庫，不能退回 sqlite，也不能碰到開發用資料庫。
test('tests run on the MySQL testing database', function () {
    $connection = DB::connection();

    expect($connection->getDriverName())->toBe('mysql')
        ->and($connection->getDatabaseName())->toBe('testing')
        ->and(DB::scalar('select database()'))->toBe('testing')
        ->and(DB::scalar('select version()'))->toStartWith('8.0.');
});
