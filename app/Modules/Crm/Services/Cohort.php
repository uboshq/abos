<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৪ — কোহর্ট রিপোর্ট (NEXUS §২.৯, HubSpot/Zoho cohort)।
 *
 * ⓘ দল = যে মাসে গ্রাহক প্রথম পাকা বিল পেয়েছেন (সব সময়ের প্রথম, তাই পুরনো ক্রেতা নতুন দলে ঢোকেন না)। ঘর = দলের মাস থেকে k মাস পরে
 *   দলের কতজন আবার কিনেছেন, সংখ্যা আর শতাংশ (intdiv — float নয়)। ঘর ০ মানে দলের মাপ (১০০%)।
 * ⛔ বিক্রির তথ্য কেবল Core contract দিয়ে ([[CustomerSalesFilters::monthsBought()]]); বিল হেডারে বাছা শাখার, গ্রাহক দেখার শাখার
 *   ([[Customer::scopeInViewedBranch()]]) — ডিলারের দেয়াল Customer-এর নিজের scope।
 */
final class Cohort
{
    public const SPANS = [6, 12];

    public function __construct(private readonly CustomerSalesFilters $sales) {}

    /**
     * ⓘ members — প্রতিটা দলের গ্রাহক (id => পরে আবার কিনেছেন কি না); দলের সারি থেকে খোলা তালিকা এটাই পড়ে (ba3, 20 Dec 2026)
     *
     * @return array{on: bool, months: list<string>, rows: list<array{month: string, size: int, cells: list<array{n: int, pct: int}|null>}>, totals: array{customers: int, came_back: int, pct: int}, members: array<string, array<int, bool>>}
     */
    public function build(int $span = 12, ?CarbonImmutable $today = null): array
    {
        $span = in_array($span, self::SPANS, true) ? $span : 12;
        $today ??= CarbonImmutable::today();
        $start = $today->startOfMonth()->subMonths($span - 1);
        $months = [];
        for ($m = $start; $m <= $today; $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $empty = ['on' => false, 'months' => $months, 'rows' => [], 'totals' => ['customers' => 0, 'came_back' => 0, 'pct' => 0], 'members' => []];

        $data = $this->sales->monthsBought($start->toDateString(), $today->toDateString());
        if ($data === null) {
            return $empty;
        }
        $ids = array_values(array_unique(array_column($data['months'], 'customer_id')));
        $seen = array_fill_keys(Customer::query()->inViewedBranch()->whereIn('customers.id', $ids ?: [0])
            ->pluck('customers.id')->map(fn ($id) => (int) $id)->all(), true);

        $index = array_flip($months);
        $cohortOf = [];
        foreach ($data['first'] as $id => $firstOn) {
            $first = substr($firstOn, 0, 7);
            if (isset($seen[$id], $index[$first])) {
                $cohortOf[$id] = $first;
            }
        }

        /** @var array<string, array<int, array<int, true>>> $hits */
        $hits = [];
        foreach ($data['months'] as $r) {
            $id = $r['customer_id'];
            if (! isset($cohortOf[$id], $index[$r['month']])) {
                continue;
            }
            $k = $index[$r['month']] - $index[$cohortOf[$id]];
            if ($k >= 0) {
                $hits[$cohortOf[$id]][$k][$id] = true;
            }
        }

        $rows = [];
        $customers = 0;
        $cameBack = [];
        foreach ($months as $i => $month) {
            $size = count(array_keys($cohortOf, $month, true));
            $cells = [];
            for ($k = 0; $k < $span; $k++) {
                if ($i + $k >= count($months)) {
                    $cells[] = null;

                    continue;
                }
                $n = $k === 0 ? $size : count($hits[$month][$k] ?? []);
                $cells[] = ['n' => $n, 'pct' => $size === 0 ? 0 : intdiv($n * 100, $size)];
                if ($k > 0) {
                    foreach (array_keys($hits[$month][$k] ?? []) as $id) {
                        $cameBack[$id] = true;
                    }
                }
            }
            $customers += $size;
            $rows[] = ['month' => $month, 'size' => $size, 'cells' => $cells];
        }

        $members = [];
        foreach ($cohortOf as $id => $month) {
            $members[$month][$id] = isset($cameBack[$id]);
        }

        return ['on' => true, 'months' => $months, 'rows' => $rows,
            'totals' => ['customers' => $customers, 'came_back' => count($cameBack), 'pct' => $customers === 0 ? 0 : intdiv(count($cameBack) * 100, $customers)],
            'members' => $members];
    }
}
