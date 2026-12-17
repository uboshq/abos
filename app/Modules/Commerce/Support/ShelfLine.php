<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

use App\Modules\Commerce\Models\FlashSaleLine;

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
        // ⭐ D5চ — এই দাম ফ্ল্যাশ সেলের হলে তার সারি (অর্ডারে একক গোনা হয়, [[FlashSales::claim()]])
        public readonly ?FlashSaleLine $flash = null,
        // ⭐ D6খ — ফ্ল্যাশ সেলে থাকলে সেলের আগের দাম (ফিডের price); নইলে null
        public readonly ?string $regular = null,
    ) {}
}
