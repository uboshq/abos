<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * এক দোকানে এক পণ্যের তাকের সারি: দাম (দামের তালিকায় না থাকলে null), বিক্রয়যোগ্য মজুদ, অবস্থা।
 */
final class ShelfLine
{
    public function __construct(
        public readonly int $productId,
        public readonly ?string $price,
        public readonly string $sellable,
        public readonly ShelfState $state,
    ) {}
}
