<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ক্রেতার BIN (বাংলাদেশের ভ্যাট নিবন্ধন নম্বর) চেকআউটে — দোকানের সুইচ `ask_bin` চালু থাকলে ঐচ্ছিক ঘর।
 *   ⓘ নিয়ম: ফাঁকা, ড্যাশ আর বিন্দু বাদে ৯ বা ১৩ সংখ্যা (পুরনো ৯ অঙ্কের BIN আর ২০১৯-এর পরের ১৩ অঙ্কের)। বাংলা অঙ্কও চলে।
 *   ⓘ আগে থেকে ভরা: গ্রাহকের খাতায় BIN-এর ঘর থাকলে সেটা, নইলে এই ক্রেতার এই দোকানের শেষ অর্ডারের BIN।
 */
final class BuyerBin
{
    public const PATTERN = '/^(\d{9}|\d{13})$/';

    /** ⓘ লেখা থেকে কেবল অঙ্ক (বাংলা অঙ্ক ইংরেজিতে); ফাঁকা হলে null */
    public static function normalize(?string $raw): ?string
    {
        $s = strtr(trim((string) $raw), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $s = preg_replace('/[\s\-.\/]+/u', '', $s) ?? '';

        return $s === '' ? null : $s;
    }

    public static function valid(?string $normalized): bool
    {
        return $normalized === null || preg_match(self::PATTERN, $normalized) === 1;
    }

    public function prefill(Storefront $shop, ?Customer $buyer): ?string
    {
        if (! (bool) $shop->ask_bin || $buyer === null) {
            return null;
        }

        // ⓘ গ্রাহকের খাতায় BIN-এর ঘর (Customer মডিউল) — থাকলে আর ভরা থাকলে সেটাই আগে
        if (Schema::hasColumn($buyer->getTable(), 'bin')) {
            $own = self::normalize((string) $buyer->getAttribute('bin'));
            if ($own !== null && self::valid($own)) {
                return $own;
            }
        }

        return OnlineOrder::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)
            ->whereNotNull('buyer_bin')->latest('id')->value('buyer_bin');
    }
}
