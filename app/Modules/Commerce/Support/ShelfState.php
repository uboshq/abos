<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * দোকানের তাকে একটা পণ্যের অবস্থা ([[ShopShelf]])। প্রথম তিনটা ক্রেতা দেখে, বাকিগুলো লুকানো — কারণসহ,
 * যাতে "অনলাইন পণ্য" পর্দা বলতে পারে কেন দেখাচ্ছে না।
 */
enum ShelfState: string
{
    case ON_SALE = 'on_sale';
    case LOW = 'low';

    /** ⭐ গ্যাপ ৬৫ — আসার আগেই অর্ডার (মজুদ ধরা হয় না) */
    case PREORDER = 'preorder';

    /** ⭐ গ্যাপ ৬৫ — শেষ হয়ে গেলেও অর্ডার নেওয়া (মাল এলে পাঠানো) */
    case BACKORDER = 'backorder';
    /** ⓘ দেখায়, কিন্তু কেনা যায় না (দোকানের নিয়ম "শেষ দেখাও") */
    case SOLD_OUT = 'sold_out';

    case SOLD_OUT_HIDDEN = 'sold_out_hidden';
    case NO_PRICE = 'no_price';
    case PRODUCT_OFF = 'product_off';
    case OUT_OF_WINDOW = 'out_of_window';
    case NOT_PUBLISHED = 'not_published';
    case SHOP_NOT_LIVE = 'shop_not_live';

    public function buyerSees(): bool
    {
        return in_array($this, [self::ON_SALE, self::LOW, self::SOLD_OUT, self::PREORDER, self::BACKORDER], true);
    }

    public function canBeBought(): bool
    {
        return in_array($this, [self::ON_SALE, self::LOW, self::PREORDER, self::BACKORDER], true);
    }

    /** ⭐ গ্যাপ ৬৫ — মজুদ না ধরে আগাম অর্ডার */
    public function isAdvance(): bool
    {
        return $this === self::PREORDER || $this === self::BACKORDER;
    }
}
