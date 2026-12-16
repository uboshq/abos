<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * দোকানের অবস্থা: খসড়া → চালু → বন্ধ (NEXUS dc_storefronts.status)।
 *
 * ⓘ খসড়া দোকান শুধু পাসওয়ার্ডে দেখা যায়, গুগলে আসে না। বন্ধ দোকান আবার চালু করা যায়, তবে খসড়ায় ফেরে না।
 */
enum StorefrontStatus: string
{
    case DRAFT = 'draft';
    case LIVE = 'live';
    case CLOSED = 'closed';

    /** @return list<self> */
    public function canMoveTo(): array
    {
        return match ($this) {
            self::DRAFT => [self::LIVE, self::CLOSED],
            self::LIVE => [self::CLOSED],
            self::CLOSED => [self::LIVE],
        };
    }
}
