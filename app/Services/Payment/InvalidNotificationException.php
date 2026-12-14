<?php

namespace App\Services\Payment;

use RuntimeException;

/**
 * 付款通知不能接受：檢查碼不符、特店編號不符、找不到金流紀錄，或綠界交易編號已被別筆使用。
 * 端點不回 1|OK，資料庫不做任何變更。
 */
class InvalidNotificationException extends RuntimeException {}
