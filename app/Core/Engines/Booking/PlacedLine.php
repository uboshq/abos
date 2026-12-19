<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking;

use Carbon\CarbonImmutable;

/**
 * ⭐ ইঞ্জিনের বসানো একটা লাইন — কোন কর্মী, কোন রিসোর্স, কখন, আর কোন কোন ঘর ধরা হবে।
 */
final class PlacedLine
{
    /**
     * @param  list<int>  $resourceIds
     * @param  list<int>  $proCells  কর্মীর ধরা ঘর (অপেক্ষার টুকরো বাদ — তখন কর্মী অন্য গ্রাহক নিতে পারেন)
     * @param  list<int>  $resourceCells  রিসোর্সের ধরা ঘর (পুরো সময়)
     * @param  array<string, true>  $sharedCells  "resId:cell" — একই বুকিংয়ের আগের লাইন আগেই ধরেছে (কাপল রুম), আবার লেখা হয় না
     */
    public function __construct(
        public readonly int $serviceId,
        public readonly ?int $variantId,
        public readonly ?int $professionalId,
        public readonly bool $anyPro,
        public readonly array $resourceIds,
        public readonly CarbonImmutable $startsAt,
        public readonly CarbonImmutable $endsAt,
        public readonly string $price,
        public readonly array $proCells,
        public readonly array $resourceCells,
        public readonly array $sharedCells = [],
    ) {}
}
