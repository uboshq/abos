<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Modules\Crm\Models\Activity;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর: কোন গ্রাহক কোন পণ্য-শ্রেণি এখনো কেনেননি, অথচ তাঁর মতো ক্রেতারা কেনেন।
 *
 * ⓘ নিয়ম সাদা, কারণ দেখানো (বাইরের AI নেই): "যাঁরা ক কেনেন তাঁদের ৬০% খ-ও কেনেন" — শ্রেণি-জোড়ার আস্থা
 *   (|ক ∩ খ| ÷ |ক|), গ্রাহকের কেনা শ্রেণিগুলোর মধ্যে যেটা সবচেয়ে জোরালো। ক-এর ক্রেতা অন্তত MIN_BUYERS জন, আস্থা অন্তত MIN_PCT%।
 * ⛔ বিক্রির তথ্য কেবল Core contract দিয়ে ([[CustomerSalesFilters::categoriesBought()]]) — Sales-এর মডেল ছোঁয়া নয়।
 * ⛔ শাখার দেয়াল: বিল হেডারে বাছা শাখার, গ্রাহক দেখার শাখার ([[Customer::scopeInViewedBranch()]])।
 * ⓘ শতাংশ পূর্ণসংখ্যায় (intdiv) — float নেই।
 */
final class CrossSell
{
    public const MONTHS = 12;

    public const MIN_BUYERS = 5;

    public const MIN_PCT = 30;

    public function __construct(private readonly CustomerSalesFilters $sales) {}

    /**
     * @return array{on: bool, categories: array<int, array{name: string, buyers: int}>, customers: array<int, array{bought: array<int, string>, total: string, ideas: list<array{category_id: int, pct: int, because: int}>}>}
     */
    public function map(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $rows = $this->sales->categoriesBought($today->subMonths(self::MONTHS)->toDateString(), $today->toDateString());
        if ($rows === null) {
            return ['on' => false, 'categories' => [], 'customers' => []];
        }

        $seen = array_flip(Customer::query()->inViewedBranch()
            ->whereIn('customers.id', array_values(array_unique(array_column($rows, 'customer_id'))) ?: [0])
            ->pluck('customers.id')->map(fn ($id) => (int) $id)->all());

        $categories = [];
        $buyers = [];
        $customers = [];
        foreach ($rows as $r) {
            if (! isset($seen[$r['customer_id']])) {
                continue;
            }
            $categories[$r['category_id']] ??= ['name' => app()->getLocale() === 'bn' && $r['name_bn'] !== null ? $r['name_bn'] : $r['name_en'], 'buyers' => 0];
            $buyers[$r['category_id']][$r['customer_id']] = true;
            $customers[$r['customer_id']]['bought'][$r['category_id']] = $r['amount'];
        }
        foreach ($buyers as $cat => $set) {
            $categories[$cat]['buyers'] = count($set);
        }

        $pct = $this->confidence($buyers);
        foreach ($customers as $id => &$c) {
            $c['total'] = array_reduce($c['bought'], fn (string $sum, string $a) => bcadd($sum, $a, 4), '0');
            $ideas = [];
            foreach ($categories as $gap => $_) {
                if (isset($c['bought'][$gap])) {
                    continue;
                }
                $best = null;
                foreach (array_keys($c['bought']) as $have) {
                    $p = $pct[$have][$gap] ?? 0;
                    if ($p >= self::MIN_PCT && ($best === null || $p > $best['pct'])) {
                        $best = ['category_id' => $gap, 'pct' => $p, 'because' => $have];
                    }
                }
                if ($best !== null) {
                    $ideas[] = $best;
                }
            }
            usort($ideas, fn ($a, $b) => $b['pct'] <=> $a['pct'] ?: $a['category_id'] <=> $b['category_id']);
            $c['ideas'] = array_slice($ideas, 0, 3);
        }
        unset($c);
        uasort($categories, fn ($a, $b) => $b['buyers'] <=> $a['buyers']);

        return ['on' => true, 'categories' => $categories, 'customers' => $customers];
    }

    /**
     * আস্থা — ক-এর ক্রেতাদের কত ভাগ খ-ও কেনেন; ক-এর ক্রেতা MIN_BUYERS-এর কম হলে জোড়াই নেই।
     *
     * @param  array<int, array<int, true>>  $buyers
     * @return array<int, array<int, int>>
     */
    private function confidence(array $buyers): array
    {
        $out = [];
        foreach ($buyers as $a => $setA) {
            $n = count($setA);
            if ($n < self::MIN_BUYERS) {
                continue;
            }
            foreach ($buyers as $b => $setB) {
                if ($a === $b) {
                    continue;
                }
                $both = count(array_intersect_key($setA, $setB));
                if ($both > 0) {
                    $out[$a][$b] = intdiv(100 * $both, $n);
                }
            }
        }

        return $out;
    }

    /**
     * ফাঁকা ঘর থেকে নিজের জন্য একটা কাজ — "খ-এর প্রস্তাব দিন", কালকের তারিখে।
     * ⛔ কেবল ছকে দেখানো প্রস্তাবে; একই গ্রাহকের একই খোলা কাজ দুবার নয় (গ্রাহকের সারিতে তালা দিয়ে দেখা)।
     */
    public function followUp(int $customerId, int $categoryId, int $userId, ?CarbonImmutable $today = null): Activity
    {
        $today ??= CarbonImmutable::today();
        $map = $this->map($today);
        $idea = collect($map['customers'][$customerId]['ideas'] ?? [])->firstWhere('category_id', $categoryId);
        if ($idea === null) {
            throw new InvalidArgumentException(__('crm::crosssell.not_an_idea'));
        }
        $subject = __('crm::crosssell.task_subject', ['category' => $map['categories'][$categoryId]['name']]);

        return DB::transaction(function () use ($customerId, $userId, $subject, $idea, $map, $today): Activity {
            Customer::query()->inViewedBranch()->whereKey($customerId)->lockForUpdate()->firstOrFail();
            if (Activity::query()->where('customer_id', $customerId)->where('status', 'open')->where('subject', $subject)->exists()) {
                throw new InvalidArgumentException(__('crm::crosssell.already'));
            }

            return app(Activities::class)->schedule([
                'kind' => 'todo', 'subject' => $subject, 'owner_user_id' => $userId, 'customer_id' => $customerId,
                'due_at' => $today->addDay()->setTime(10, 0),
                'description' => __('crm::crosssell.because', ['pct' => $idea['pct'], 'have' => $map['categories'][$idea['because']]['name'],
                    'gap' => $map['categories'][$idea['category_id']]['name']]),
            ], $userId);
        });
    }
}
