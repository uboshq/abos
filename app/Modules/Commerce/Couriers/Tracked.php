<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Support\ShipmentStatus;

/**
 * ⓘ কুরিয়ারের সার্ভার যা বলল — আমাদের ধাপ, তার নিজের শব্দ, আর (জানালে) চার্জ।
 * ⛔ `null` ধাপ = উত্তর পাওয়া যায়নি বা অচেনা শব্দ — কিছুই বদলায় না।
 */
final class Tracked
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?ShipmentStatus $status,
        public readonly ?string $said,
        public readonly ?string $fee = null,
        public readonly array $raw = [],
    ) {}
}
