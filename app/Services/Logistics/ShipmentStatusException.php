<?php

namespace App\Services\Logistics;

use RuntimeException;

/**
 * 物流狀態推進不了：還沒建物流單、已經是最後一步，或狀態已被別人推進過。訊息會顯示在後台物流頁。
 */
class ShipmentStatusException extends RuntimeException {}
