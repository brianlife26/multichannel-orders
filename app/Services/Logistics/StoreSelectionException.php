<?php

namespace App\Services\Logistics;

use RuntimeException;

/**
 * 不能選門市，或綠界送回的選店結果不能用。訊息會直接顯示給消費者。
 */
class StoreSelectionException extends RuntimeException {}
