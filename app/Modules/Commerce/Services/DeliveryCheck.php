<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Hub;
use App\Modules\Commerce\Models\Storefront;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * ⭐ গ্যাপ ৪৮ — পণ্যের পাতায় "আপনার এলাকায় ডেলিভারি" (Daraz/Flipkart-এর এলাকা যাচাই, Shopify-র delivery-date অ্যাপ):
 *    ক্রেতা এলাকা লেখেন → দোকান সেখানে পাঠায় কি না, চার্জ কত, কবে পৌঁছাবে।
 * ⓘ চেকআউটের একই নিয়মে ([[OnlineOrders::place()]]): দ্রুত হাব আগে, তারপর জোন; "কেবল জোনের এলাকায়" দোকানে জোন না মিললে "পাঠাই না"।
 * ⛔ কেবল দেখানো — কিছু লেখা হয় না, দাম বা মজুদ ছোঁয় না।
 */
final class DeliveryCheck
{
    public const MAX_AREA = 60;

    /** ⓘ রিভিউ — এলাকার পরামর্শ কতক্ষণ ক্যাশে (জোন বদলালে বড়জোর এতক্ষণ পুরোনো তালিকা) */
    public const AREAS_SECONDS = 600;

    /**
     * @return array{area: string, state: 'hub'|'zone'|'none'|'ask', charge: ?string, on: ?string, minutes: ?int, free_over?: ?string}|null
     */
    public function for(Storefront $shop, ?string $area): ?array
    {
        $area = mb_substr(trim(strip_tags((string) $area)), 0, self::MAX_AREA);

        if ($area === '') {
            return null;
        }

        $zone = DeliveryZone::forArea($area);
        $hub = app(QuickCommerce::class)->hubFor($shop, $area);

        // ⓘ রিভিউ — দোকানের চালু (সই হওয়া) ফ্রি ডেলিভারির নিয়ম, চার্জ থাকলে দেখানো ([[FreeDelivery::active()]])
        $free = fn (?string $charge) => $charge !== null && bccomp($charge, '0', 4) > 0
            ? (($rule = app(FreeDelivery::class)->active($shop)) !== null ? (string) $rule->min_goods : null) : null;

        if ($hub !== null) {
            $charge = $zone !== null ? (string) $zone->charge : null;

            return ['area' => $area, 'state' => 'hub', 'charge' => $charge, 'on' => null, 'minutes' => (int) $hub->promise_minutes, 'free_over' => $free($charge)];
        }

        if ($zone !== null) {
            return ['area' => $area, 'state' => 'zone', 'charge' => (string) $zone->charge,
                'on' => app(DeliveryPromise::class)->on($zone, null, null), 'minutes' => null, 'free_over' => $free((string) $zone->charge)];
        }

        return ['area' => $area, 'state' => (bool) $shop->zones_only ? 'none' : 'ask', 'charge' => null, 'on' => null, 'minutes' => null];
    }

    /**
     * ⓘ পরামর্শের তালিকা (বড়জোর ২০০): এই দোকানের নিজের দ্রুত হাবের এলাকা আগে, তারপর দোকানের কোম্পানির চালু জোনের এলাকা।
     * ⓘ রিভিউ (abos-64) — দোকান ধরে (অন্য কোম্পানি/অন্য দোকানের হাব নয়), দোকানপিছু ক্যাশে [[AREAS_SECONDS]]।
     *
     * @return list<string>
     */
    public function areas(Storefront $shop): array
    {
        return Cache::remember('commerce.delivery_areas.'.$shop->id, self::AREAS_SECONDS, function () use ($shop): array {
            $names = [];
            $add = function (string $a) use (&$names): void {
                $a = trim($a);
                if ($a !== '') {
                    $names[mb_strtolower($a)] ??= $a;
                }
            };

            foreach (Hub::query()->where('storefront_id', $shop->id)->where('is_active', true)->orderBy('id')->get(['id', 'areas']) as $hub) {
                foreach ((array) ($hub->areas ?? []) as $a) {
                    $add((string) $a);
                }
            }

            foreach (DeliveryZone::query()->withoutGlobalScopes()->where('company_id', $shop->company_id)->where('is_active', true)->orderBy('id')->get(['id', 'areas']) as $zone) {
                foreach (explode(',', (string) $zone->areas) as $a) {
                    $add($a);
                }
            }

            return array_slice(array_values($names), 0, 200);
        });
    }

    public static function day(?string $date): ?string
    {
        return $date === null ? null : CarbonImmutable::parse($date)->translatedFormat('D, d M Y');
    }
}
