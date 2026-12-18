<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Franchise;

use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — এক মাসের রয়্যালটির হিসাব (মালিকের পরিকল্পনা ৪.৩), টাকার কাজ সব bcmath-এ, float নয়:
 *   · percent — নিট বিক্রির শতাংশ (নিট = ভ্যাট, ছাড় আর ফেরত বাদে; [[FranchiseService::netSales()]]);
 *   · fixed — মাসে নির্দিষ্ট টাকা;
 *   · tier — ধাপের হার, প্রান্তিক: প্রতিটা ধাপের ভেতরের অংশ তার নিজের হারে (["from" => টাকা, "percent" => হার], ছোট থেকে বড়);
 *   · minimum — ওপরের যেকোনোটার সাথে: হিসাব কম হলে সর্বনিম্নটাই।
 *   management ধরনে (পরিচালনা/যৌথ উদ্যোগ) management_fee_percent থাকলে রয়্যালটি = নিট বিক্রির সেই শতাংশ।
 *   মার্কেটিং ফান্ড আলাদা: নিট বিক্রির marketing_percent। ভ্যাট আর উৎসে কর (১০%) রয়্যালটি + মার্কেটিং-এর ওপর;
 *   ফ্র্যাঞ্চাইজি উৎসে কর কেটে রাখেন, তাই পাওনা = রয়্যালটি + মার্কেটিং + ভ্যাট − উৎসে কর।
 *   মাস্টারের নিচের দোকান হলে মাস্টার হেড-অফিসকে দেন: রয়্যালটির master_share_percent (মাস্টারের নিজের চুক্তিতে লেখা)।
 */
final class RoyaltyCalculator
{
    private const SCALE = 4;

    /**
     * @return array{royalty: string, marketing: string, master_share: string, vat: string, wht: string, total_due: string, workings: array<string, mixed>}
     */
    public function compute(FranchiseAgreement $agreement, string $netSales, string $vatPercent, string $whtPercent): array
    {
        $net = bccomp($netSales, '0', self::SCALE) < 0 ? '0' : $netSales;
        $rule = (array) ($agreement->royalty ?? []);
        $mode = (string) ($rule['mode'] ?? 'percent');
        $workings = ['net_sales' => $net, 'mode' => $mode];

        if ($agreement->type === 'management' && $agreement->management_fee_percent !== null) {
            $royalty = $this->pct($net, (string) $agreement->management_fee_percent);
            $workings['mode'] = 'management_fee';
        } else {
            $royalty = match ($mode) {
                'fixed' => $this->money((string) ($rule['fixed'] ?? '0')),
                'tier' => $this->tiers($net, (array) ($rule['tiers'] ?? []), $workings),
                default => $this->pct($net, (string) ($rule['percent'] ?? '0')),
            };
        }
        $minimum = $this->money((string) ($rule['minimum'] ?? '0'));
        if (bccomp($royalty, $minimum, self::SCALE) < 0) {
            $workings['minimum_applied'] = $minimum;
            $royalty = $minimum;
        }

        $marketing = $this->pct($net, (string) ($agreement->marketing_percent ?? '0'));
        $fees = bcadd($royalty, $marketing, self::SCALE);
        $vat = $this->pct($fees, $vatPercent);
        $wht = $this->pct($fees, $whtPercent);
        $masterShare = '0.0000';
        $parent = $agreement->parent_agreement_id !== null ? $agreement->parent : null;
        if ($parent !== null && $parent->master_share_percent !== null) {
            $masterShare = $this->pct($royalty, (string) $parent->master_share_percent);
            $workings['master_share_percent'] = (string) $parent->master_share_percent;
        }

        return ['royalty' => $royalty, 'marketing' => $marketing, 'master_share' => $masterShare, 'vat' => $vat, 'wht' => $wht,
            'total_due' => bcsub(bcadd($fees, $vat, self::SCALE), $wht, self::SCALE), 'workings' => $workings];
    }

    /** @param list<array{from?: mixed, percent?: mixed}> $tiers */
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
            $part = bcsub($top, $from, self::SCALE);
            $amount = $this->pct($part, (string) $t['percent']);
            $slabs[] = ['from' => $from, 'to' => $top, 'percent' => (string) $t['percent'], 'amount' => $amount];
            $total = bcadd($total, $amount, self::SCALE);
        }
        $workings['tiers'] = $slabs;

        return $this->money($total);
    }

    private function pct(string $amount, string $percent): string
    {
        return $this->money(bcdiv(bcmul($amount, $percent, 8), '100', 8));
    }

    /** ৪ ঘরে গোল (অর্ধেক হলে ওপরে) */
    private function money(string $v): string
    {
        $v = is_numeric($v) ? $v : '0';
        $half = bccomp($v, '0', 8) < 0 ? '-0.00005' : '0.00005';

        return bcadd(bcadd($v, $half, 8), '0', self::SCALE);
    }
}
