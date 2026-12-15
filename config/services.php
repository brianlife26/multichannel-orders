<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // 綠界全方位金流。只接測試環境；值放 .env，程式碼與 repo 裡不放金鑰。
    'ecpay' => [
        'merchant_id' => env('ECPAY_MERCHANT_ID'),
        'hash_key' => env('ECPAY_HASH_KEY'),
        'hash_iv' => env('ECPAY_HASH_IV'),
        'checkout_url' => env('ECPAY_CHECKOUT_URL', 'https://payment-stage.ecpay.com.tw/Cashier/AioCheckOut/V5'),
    ],

    // 綠界國內物流（B2C 超商取貨）。特店編號和金流不同，不能共用；只接測試環境。
    'ecpay_logistics' => [
        'merchant_id' => env('ECPAY_LOGISTICS_MERCHANT_ID'),
        'map_url' => env('ECPAY_LOGISTICS_MAP_URL', 'https://logistics-stage.ecpay.com.tw/Express/map'),
        'hash_key' => env('ECPAY_LOGISTICS_HASH_KEY'),
        'hash_iv' => env('ECPAY_LOGISTICS_HASH_IV'),
        'create_url' => env('ECPAY_LOGISTICS_CREATE_URL', 'https://logistics-stage.ecpay.com.tw/Express/Create'),
        // 寄件人姓名：綠界規定中文 2～5 字或英文 4～10 字，不可有數字與符號。
        'sender_name' => env('ECPAY_LOGISTICS_SENDER_NAME', '展示商店'),
    ],

    // LINE Messaging API 推播（LINE Notify 已停止服務）。通知推給店家自己的 LINE，不推給客人。
    // token 與收件人 user ID 只放 .env；沒設定時 LINE 管道記成失敗，不影響 Email。
    'line' => [
        'channel_access_token' => env('LINE_CHANNEL_ACCESS_TOKEN'),
        'notify_to' => env('LINE_NOTIFY_TO'),
        'push_url' => env('LINE_PUSH_URL', 'https://api.line.me/v2/bot/message/push'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
