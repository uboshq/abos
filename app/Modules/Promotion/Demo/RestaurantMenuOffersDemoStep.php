<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Demo;

use App\Modules\Inventory\Models\Product;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Services\HappyHours;
use App\Modules\Promotion\Services\PromotionLifecycle;
use App\Modules\Promotion\Services\PromotionRules;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Promotion\Support\ScopeKind;
use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;

/**
 * ⭐ রেস্টুরেন্টের ডেমো দোকানের মেনুর অফার — অফারের মডিউলের নিজের ধাপ (২১ ডিসেম্বর ২০২৬; আগে [[RestaurantDemoStep]]-এর ভিতরে ছিল,
 *   কিন্তু রেস্টুরেন্ট অফারের মডিউলের ওপর নির্ভর করে না — [[BoundariesTest]])। `database/demo/restaurant.php`-এর 'extras'-এ রেস্টুরেন্টের ধাপের পরে।
 */
final class RestaurantMenuOffersDemoStep implements DemoStep
{
    public function run(DemoRun $run): void
    {
        $run->count('restaurant menu offers', $this->menuOffers($run));
    }

    /**
     * ⭐ মেনুর দাম বদল — বিকেলের চা-নাশতার happy hour (৩টা–৬টা, ১০% কম) আর রাতের মেনুতে কাচ্চির দাম ১৫% কম (CO, ২০ ডিসেম্বর ২০২৬:
     *   ডেমো দোকানের খালি তালিকা — abos-64-এর mgo হাঁটায় happy hour/markdown খালি)। অফারের নিজের পথে ([[PromotionLifecycle::draft()]],
     *   [[PromotionRules]], [[HappyHours]]) — খসড়া, তাই বিলে কিছু বদলায় না যতক্ষণ না কেউ চালু করেন; বাইরে কিছু যায় না।
     * ⓘ বারবার চালানো নিরাপদ: অফারের নাম চিহ্ন। Promotion বন্ধ থাকলে বাদ, কারণসহ।
     */
    private function menuOffers(DemoRun $run): int
    {
        if (! class_exists(Promotion::class) || ! \Illuminate\Support\Facades\Schema::hasTable((new Promotion)->getTable())) {
            $run->note('restaurant menu offers skipped: the promotion module is not here');

            return 0;
        }
        $kacchi = Product::query()->where('code', 'RD-KACCHI')->value('id');
        $plan = [
            ['Tea-time happy hour 3–6 pm — 10% off', 'বিকেলের চা-নাশতা 3টা–6টা — 10% কম', '10', fn (Promotion $o) => app(HappyHours::class)->set($o, '15:00', '18:00', [])],
            ['Kacchi on the night menu — 15% off', 'রাতের মেনুতে কাচ্চি — 15% কম', '15', fn (Promotion $o) => $kacchi !== null ? app(PromotionRules::class)->addScope($o, ScopeKind::PRODUCT, (int) $kacchi) : null],
        ];
        $made = 0;
        foreach ($plan as [$en, $bn, $percent, $extra]) {
            $name = 'Restaurant demo: '.$en;
            if (Promotion::query()->where('name_en', $name)->exists()) {
                continue;
            }
            $offer = app(PromotionLifecycle::class)->draft([
                'type' => PromotionType::PERCENT_DISCOUNT->value, 'name_en' => $name, 'name_bn' => $bn,
                'starts_on' => today()->toDateString(), 'ends_on' => today()->addMonths(2)->toDateString(),
            ]);
            app(PromotionRules::class)->addStep($offer, ['condition_kind' => 'value', 'value_from' => '0', 'benefit_kind' => 'percent', 'amount' => $percent]);
            $extra($offer);
            $made++;
        }

        return $made;
    }
}
