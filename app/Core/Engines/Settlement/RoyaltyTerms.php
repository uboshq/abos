<?php

declare(strict_types=1);

namespace App\Core\Engines\Settlement;

use Carbon\CarbonImmutable;

/**
 * ⭐ নিষ্পত্তি ইঞ্জিন — এক চুক্তির রয়্যালটির শর্ত, মডিউলের টেবিল থেকে তুলে আনা ([[Contracts\SettlementStore::royaltyTerms()]])।
 *   টাকা আর হার সব string (bcmath), float নয়।
 */
final class RoyaltyTerms
{
    /**
     * @param  'percent'|'fixed'|'tier'  $mode
     * @param  list<array{from: string, percent: string}>  $tiers
     */
    public function __construct(
        public readonly int $payerCompanyId,
        public readonly string $mode,
        public readonly string $percent = '0',
        public readonly string $fixed = '0',
        public readonly array $tiers = [],
        public readonly string $minimum = '0',
        public readonly string $marketingPercent = '0',
        public readonly ?string $managementFeePercent = null,
        public readonly ?string $upstreamSharePercent = null,
        public readonly bool $abroad = false,
        public readonly bool $live = true,
        public readonly ?CarbonImmutable $startsOn = null,
        public readonly ?CarbonImmutable $endsOn = null,
    ) {}
}
