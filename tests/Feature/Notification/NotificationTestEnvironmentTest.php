<?php

/*
 * 本機 .env 填了真的 LINE 設定時，測試不能讀到：否則付款、出貨相關測試會真的推 LINE 給店家。
 * phpunit.xml 把兩個 LINE 環境變數設成空值；這支測試確認那兩行還在。
 */

test('測試環境讀不到真的 LINE 設定', function () {
    expect(config('services.line.channel_access_token'))->toBeEmpty()
        ->and(config('services.line.notify_to'))->toBeEmpty();
});
