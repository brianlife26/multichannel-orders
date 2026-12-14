<?php

namespace App\Services\Payment;

use RuntimeException;

/**
 * 這張訂單現在不能付款，訊息可以直接顯示給消費者。
 */
class PaymentNotAllowedException extends RuntimeException {}
