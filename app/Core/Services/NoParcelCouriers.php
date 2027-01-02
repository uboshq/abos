<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ParcelCouriers;
use LogicException;

/** কুরিয়ারের ইঞ্জিন বসানো নেই — বাছাই খালি, তাই কেউ পার্সেল বুক করতে চায় না */
final class NoParcelCouriers implements ParcelCouriers
{
    public function choices(): array
    {
        return [];
    }

    public function zones(): array
    {
        return [];
    }

    public function zoneFor(?string $area): ?int
    {
        return null;
    }

    public function shipsOrderItself(int $salesOrderId): bool
    {
        return false;
    }

    public function book(int $courierId, array $parcel, ?int $zoneId): array
    {
        throw new LogicException('No parcel couriers are installed.');
    }

    public function has(int $courierId, string $invoice): ?bool
    {
        return null;
    }

    public function track(int $courierId, string $consignment, ?string $tracking): array
    {
        return ['status' => null, 'said' => null, 'fee' => null];
    }

    public function askToCancel(int $courierId, string $consignment, ?string $tracking): bool
    {
        return false;
    }

    public function moneyAccount(int $courierId): ?array
    {
        return null;
    }
}
