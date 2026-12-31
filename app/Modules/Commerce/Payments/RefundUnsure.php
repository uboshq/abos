<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

use RuntimeException;

/**
 * The refund was sent and the gateway gave no usable answer (1 Jan 2027): the money may already be on its way back.
 * Never "refused" - a second try could pay the buyer twice. The row waits for the number from the merchant portal
 * ([[OnlinePayments::refund()]]).
 */
final class RefundUnsure extends RuntimeException {}
