<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\OnlinePaymentRecheck;

/** No Commerce module - nobody to ask; nothing is decided */
final class NoOnlinePaymentRecheck implements OnlinePaymentRecheck
{
    public function recheck(int $gatewayId, array $attempt): array
    {
        return ['ok' => false, 'gateway_ref' => null, 'amount' => null, 'currency' => null, 'reason' => 'no_gateway', 'raw' => [], 'pending' => true];
    }
}
