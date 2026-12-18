<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Storefront;
use Carbon\CarbonImmutable;

/**
 * ⭐ গ্যাপ ৪৮ — পণ্যের পাতায় "আপনার এলাকায় ডেলিভারি" (Daraz/Flipkart-এর এলাকা যাচাই, Shopify-র delivery-date অ্যাপ):
 *    ক্রেতা এলাকা লেখেন → দোকান সেখানে পাঠায় কি না, চার্জ কত, কবে পৌঁছাবে।
 * ⓘ চেকআউটের একই নিয়মে ([[OnlineOrders::place()]]): দ্রুত হাব আগে, তারপর জোন; "কেবল জোনের এলাকায়" দোকানে জোন না মিললে "পাঠাই না"।
 * ⛔ কেবল দেখানো — কিছু লেখা হয় না, দাম বা মজুদ ছোঁয় না।
 */
final class DeliveryCheck
{
    public const MAX_AREA = 60;

    /**
     * @return array{area: string, state: 'hub'|'zone'|'none'|'ask', charge: ?string, on: ?string, minutes: ?int}|null
     */
    public function for(Storefront $shop, ?string $area): ?array
    {
        $area = mb_substr(trim(strip_tags((string) $area)), 0, self::MAX_AREA);

        if ($area === '') {
            return null;
        }

        $zone = DeliveryZone::forArea($area);
        $hub = app(QuickCommerce::class)->hubFor($shop, $area);

        if ($hub !== null) {
            return ['area' => $area, 'state' => 'hub', 'charge' => $zone !== null ? (string) $zone->charge : null, 'on' => null, 'minutes' => (int) $hub->promise_minutes];
        }

        if ($zone !== null) {
            return ['area' => $area, 'state' => 'zone', 'charge' => (string) $zone->charge,
                'on' => app(DeliveryPromise::class)->on($zone, null, null), 'minutes' => null];
        }

        return ['area' => $area, 'state' => (bool) $shop->zones_only ? 'none' : 'ask', 'charge' => null, 'on' => null, 'minutes' => null];
    }

    /** @return list<string> চালু জোনের এলাকার নাম, পরামর্শের তালিকার জন্য (বড়জোর ২০০) */
    public function areas(): array
    {
        $names = [];

        foreach (DeliveryZone::query()->where('is_active', true)->orderBy('id')->get(['id', 'areas']) as $zone) {
            foreach (explode(',', (string) $zone->areas) as $a) {
                $a = trim($a);
                if ($a !== '') {
                    $names[mb_strtolower($a)] = $a;
                }
            }
        }

        return array_slice(array_values($names), 0, 200);
    }

    public static function day(?string $date): ?string
    {
        return $date === null ? null : CarbonImmutable::parse($date)->translatedFormat('D, d M Y');
    }
}
