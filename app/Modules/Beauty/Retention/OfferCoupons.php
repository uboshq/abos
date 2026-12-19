<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Retention;

use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Services\CouponDesk;

/**
 * ⭐ অফারের ব্যক্তিগত কুপন — কেবল [[CouponDesk::issue()]] ডাকা: এক-বারের, এক গ্রাহকে বাঁধা, দেওয়া দিনের ভেতরে।
 * ⓘ আলাদা ক্লাস যাতে [[BeautyOffers]] কুপন না পেলে (Promotion-এর "না") শতাংশে ফেরার পথটা পরীক্ষায় দেখানো যায়।
 */
class OfferCoupons
{
    public function issue(Promotion $offer, int $customerId, string $from, string $to): ?PromotionCoupon
    {
        return app(CouponDesk::class)->issue($offer, 1, null, [
            'max_uses' => 1, 'max_uses_per_customer' => 1, 'customer_id' => $customerId, 'valid_from' => $from, 'valid_to' => $to,
        ])->first();
    }
}
