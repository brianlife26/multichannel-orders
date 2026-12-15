<?php

namespace App\Services\Logistics;

use RuntimeException;

/**
 * 物流單建不起來：條件不符，或綠界回傳失敗。訊息會顯示在後台物流頁。
 */
class ShipmentCreationException extends RuntimeException {}
