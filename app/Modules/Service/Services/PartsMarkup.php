<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৫ — যন্ত্রাংশের দামের ধাপ (Tekmetric/Shopmonkey "pricing matrix"): কেনা দামের ধাপ ধরে লাভের হার।
 *   সেটিং `service.parts_markup` — প্রতি লাইনে "সীমা:হার", যেমন
 *       500:60
 *       2000:40
 *       *:25
 *   = কেনা ৫০০ পর্যন্ত +৬০%, ২০০০ পর্যন্ত +৪০%, তার ওপরে +২৫%। খালি = বন্ধ (পণ্যের বিক্রয়মূল্যই)।
 *   `service.parts_markup_round` — ওপরের দিকে কত টাকায় গোল (০ = গোল নয়)।
 *   ⓘ কেনা দাম না থাকলে (০) বিক্রয়মূল্য — শূন্যের ওপর হার বসিয়ে ফ্রি দেওয়া নয়।
 *   ⓘ কেবল দাম প্রস্তাব করে (দামের তালিকা থেকে বাছা আর আন্দাজে); টেকনিশিয়ান নিজে লেখা দাম বদলায় না।
 */
final class PartsMarkup
{
    public function __construct(private readonly SettingsService $settings) {}

    /** @return list<array{upto: ?string, pct: string}> */
    public function steps(): array
    {
        $steps = [];
        foreach (preg_split('/\R/', (string) $this->settings->get('service.parts_markup', '')) ?: [] as $line) {
            if (! preg_match('/^\s*(\*|\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)\s*$/', $line, $m)) {
                continue;
            }
            $steps[] = ['upto' => $m[1] === '*' ? null : bcadd($m[1], '0', 4), 'pct' => bcadd($m[2], '0', 4)];
        }
        usort($steps, fn (array $a, array $b): int => $a['upto'] === null ? 1 : ($b['upto'] === null ? -1 : bccomp($a['upto'], $b['upto'], 4)));

        return $steps;
    }

    public function price(Product $product): string
    {
        $sale = bcadd((string) ($product->sale_price ?? '0'), '0', 4);
        $cost = bcadd((string) ($product->purchase_price ?? '0'), '0', 4);
        $steps = $this->steps();
        if ($steps === [] || bccomp($cost, '0', 4) <= 0) {
            return $sale;
        }
        $pct = null;
        foreach ($steps as $s) {
            if ($s['upto'] === null || bccomp($cost, $s['upto'], 4) <= 0) {
                $pct = $s['pct'];
                break;
            }
        }
        if ($pct === null) {
            return $sale; // ⓘ শেষ ধাপের ওপরে আর কোনো ধাপ নেই ("*" লেখা হয়নি)
        }
        $price = Money::round(bcadd($cost, bcdiv(bcmul($cost, $pct, 6), '100', 6), 6));
        $round = (int) $this->settings->get('service.parts_markup_round', 0);
        if ($round > 0) {
            $q = bcdiv($price, (string) $round, 0);
            $price = bccomp(bcmul($q, (string) $round, 4), $price, 4) < 0 ? bcmul(bcadd($q, '1', 0), (string) $round, 4) : bcmul($q, (string) $round, 4);
        }

        return bcadd($price, '0', 4);
    }
}
