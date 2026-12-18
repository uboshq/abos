<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

/** ⓘ কুরিয়ার পার্সেল নিল — তার নম্বর, ট্র্যাকিং কোড আর (জানালে) চার্জ */
final class Booked
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $consignmentId,
        public readonly ?string $trackingCode,
        public readonly ?string $fee,
        public readonly array $raw = [],
    ) {}
}
