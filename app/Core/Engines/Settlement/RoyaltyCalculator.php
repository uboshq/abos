<?php

declare(strict_types=1);

namespace App\Core\Engines\Settlement;

/**
 * ⭐ নিষ্পত্তি ইঞ্জিন — এক মাসের রয়্যালটির হিসাব (খাঁটি গণিত, bcmath; float নয়):
 *   · percent — নিট বিক্রির শতাংশ (নিট = ভ্যাট, ছাড় আর ফেরত বাদে);
 *   · fixed — মাসে নির্দিষ্ট টাকা;
 *   · tier — ধাপের হার, প্রান্তিক: প্রতিটা ধাপের ভেতরের অংশ তার নিজের হারে;
 *   · minimum — যেকোনোটার সাথে: হিসাব কম হলে সর্বনিম্নটাই।
 *   managementFeePercent থাকলে (পরিচালনা/যৌথ উদ্যোগ) রয়্যালটি = নিট বিক্রির সেই শতাংশ।
 *   মার্কেটিং ফান্ড আলাদা। ভ্যাট আর উৎসে কর (রয়্যালটি + মার্কেটিং-এর ওপর); প্রদানকারী উৎসে কর কেটে রাখেন,
 *   তাই পাওনা = রয়্যালটি + মার্কেটিং + ভ্যাট − উৎসে কর। ওপরের স্তরের ভাগ (মাস্টার → হেড-অফিস) = রয়্যালটির upstreamSharePercent।
 */
final class RoyaltyCalculator
{
    private const SCALE = 4;

    /**
     * @return array{royalty: string, marketing: string, master_share: string, vat: string, wht: string, total_due: string, workings: array<string, mixed>}
     */
    public function compute(RoyaltyTerms $terms, string $netSales, string $vatPercent, string $whtPercent): array
    {
        $net = ! is_numeric($netSales) || bccomp($netSales, '0', self::SCALE) < 0 ? '0' : $netSales;
        $workings = ['net_sales' => $net, 'mode' => $terms->mode];

        if ($terms->managementFeePercent !== null) {
            $royalty = $this->pct($net, $terms->managementFeePercent);
            $workings['mode'] = 'management_fee';
        } else {
            $royalty = match ($terms->mode) {
                'fixed' => $this->money($terms->fixed),
                'tier' => $this->tiers($net, $terms->tiers, $workings),
                default => $this->pct($net, $terms->percent),
            };
        }
        $minimum = $this->money($terms->minimum);
        if (bccomp($royalty, $minimum, self::SCALE) < 0) {
            $workings['minimum_applied'] = $minimum;
            $royalty = $minimum;
        }

        $marketing = $this->pct($net, $terms->marketingPercent);
        $fees = bcadd($royalty, $marketing, self::SCALE);
        $vat = $this->pct($fees, $vatPercent);
        $wht = $this->pct($fees, $whtPercent);
        $upstream = '0.0000';
        if ($terms->upstreamSharePercent !== null) {
            $upstream = $this->pct($royalty, $terms->upstreamSharePercent);
            $workings['master_share_percent'] = $terms->upstreamSharePercent;
        }

        return ['royalty' => $royalty, 'marketing' => $marketing, 'master_share' => $upstream, 'vat' => $vat, 'wht' => $wht,
            'total_due' => bcsub(bcadd($fees, $vat, self::SCALE), $wht, self::SCALE), 'workings' => $workings];
    }

    /** @param list<array{from: string, percent: string}> $tiers */
    private function tiers(string $net, array $tiers, array &$workings): string
    {
        $tiers = array_values(array_filter($tiers, fn ($t): bool => is_array($t) && is_numeric($t['from'] ?? null) && is_numeric($t['percent'] ?? null)));
        usort($tiers, fn (array $a, array $b): int => bccomp((string) $a['from'], (string) $b['from'], self::SCALE));
        $total = '0';
        $slabs = [];
        foreach ($tiers as $i => $t) {
            $from = (string) $t['from'];
            if (bccomp($net, $from, self::SCALE) <= 0) {
                break;
            }
            $to = isset($tiers[$i + 1]) ? (string) $tiers[$i + 1]['from'] : null;
            $top = $to !== null && bccomp($net, $to, self::SCALE) > 0 ? $to : $net;
            $amount = $this->pct(bcsub($top, $from, self::SCALE), (string) $t['percent']);
            $slabs[] = ['from' => $from, 'to' => $top, 'percent' => (string) $t['percent'], 'amount' => $amount];
            $total = bcadd($total, $amount, self::SCALE);
        }
        $workings['tiers'] = $slabs;

        return $this->money($total);
    }

    public function pct(string $amount, string $percent): string
    {
        return $this->money(bcdiv(bcmul($amount, is_numeric($percent) ? $percent : '0', 8), '100', 8));
    }

    /** ৪ ঘরে গোল (অর্ধেক হলে ওপরে) */
    private function money(string $v): string
    {
        $v = is_numeric($v) ? $v : '0';
        $half = bccomp($v, '0', 8) < 0 ? '-0.00005' : '0.00005';

        return bcadd(bcadd($v, $half, 8), '0', self::SCALE);
    }
}
