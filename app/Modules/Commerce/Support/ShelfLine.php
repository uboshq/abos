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
        // ⭐ ক্রেতাকে দেখানো দাম — দোকান ভ্যাটসহ দেখালে পয়সায় গোল করা দর + ভ্যাট, নইলে দরই ([[ShopShelf::shown()]]); বিলের মোট = এটা × পরিমাণ
        public readonly ?string $shown = null,
        public readonly ?string $regularShown = null,
        // ⭐ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডারে কবে থেকে পাঠানো যাবে (Y-m-d), দোকানের পণ্যে লেখা থাকলে
        public readonly ?string $availableOn = null,
    ) {}

    /** ⓘ দেখানো দাম (না থাকলে দর) */
    public function shownPrice(): ?string
    {
        return $this->shown ?? $this->price;
    }
}
