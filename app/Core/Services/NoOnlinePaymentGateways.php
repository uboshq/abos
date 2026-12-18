<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\OnlinePaymentGateways;
use LogicException;

/** No Commerce module - no gateway; callers see an empty [[choices()]] and never ask for money online */
final class NoOnlinePaymentGateways implements OnlinePaymentGateways
{
    public function choices(): array
    {
        return [];
    }

    public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
    {
        throw new LogicException('No online payment gateways: the commerce module is not installed.');
    }

    public function verify(int $gatewayId, array $attempt, array $input): array
    {
        throw new LogicException('No online payment gateways: the commerce module is not installed.');
    }

    public function moneyAccount(int $gatewayId): ?array
    {
        return null;
    }
}
