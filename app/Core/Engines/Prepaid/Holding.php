<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid;

use Carbon\CarbonImmutable;

/**
 * ⭐ আগাম কেনা একটা জিনিস — প্যাকেজ, সদস্যপদ বা ওয়ালেট — ইঞ্জিনের চোখে (নকশা §6; মডিউলের টেবিল যা-ই হোক)।
 *
 * ⓘ টাকা string (bcmath, ৪ ঘর), কখনো float নয়। `released` = এ পর্যন্ত দায় থেকে আয়ে যা গেছে (ব্যবহার, সময়, মেয়াদ)।
 * `unitsTotal`/`unitsLeft` কেবল প্যাকেজে (সেশন); ওয়ালেট আর সদস্যপদে ০।
 */
final class Holding
{
    public const PACKAGE = 'package';

    public const MEMBERSHIP = 'membership';

    public const WALLET = 'wallet';

    public const KINDS = [self::PACKAGE, self::MEMBERSHIP, self::WALLET];

    public const ACTIVE = 'active';

    public function __construct(
        public readonly string $kind,
        public readonly int $id,
        public readonly int $customerId,
        public readonly int $soldBranchId,
        public readonly string $price,
        public readonly string $released,
        public readonly int $unitsTotal,
        public readonly int $unitsLeft,
        public readonly string $state,
        public readonly ?CarbonImmutable $startsOn = null,
        public readonly ?CarbonImmutable $expiresOn = null,
        public readonly ?string $label = null,
    ) {}

    /** দায়ে এখনো যা পড়ে আছে। */
    public function left(): string
    {
        return bcsub($this->price, $this->released, 4);
    }

    public function expiredOn(CarbonImmutable $day): bool
    {
        return $this->expiresOn !== null && $this->expiresOn->startOfDay()->lt($day->startOfDay());
    }
}
