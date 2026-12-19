<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\SettingsService;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\Location;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৩ — দোকান বা আউটলেটের CRM (NEXUS ৯খ-৫): তিনটা প্রশ্ন, একই পাতায়।
 *
 *   ১. চুপ: কোন দোকান N দিন কেনেনি (গত এক বছরে অন্তত একবার কিনেছে) — দেরি বেশি যার, সে আগে।
 *   ২. বাকি: কার মেয়াদ-পেরোনো বাকি বেশি — বড়টা আগে ([[CustomerSalesFilters::overdueByCustomer()]])।
 *   ৩. ফাঁক: "এলাকায় চলে কিন্তু এই দোকান রাখে না" — এক এলাকার (Location TERRITORY, না থাকলে AREA) অন্তত MIN_OUTLETS দোকান
 *      যে সময়কালে কিনেছে, তাদের অন্তত শতাংশ-সংখ্যক যে পণ্য-শ্রেণি কিনেছে, অথচ এই দোকান কেনেনি।
 *
 * ⓘ তিনটা সংখ্যা সেটিংসের সারিতে (crm.outlet.quiet_days, crm.outlet.gap_days, crm.outlet.gap_pct), টেস্টে বাঁধা।
 * ⛔ বিক্রির তথ্য কেবল Core contract দিয়ে — Sales-এর মডেল ছোঁয়া নয়; Sales বন্ধ হলে `on` = false, মিথ্যা শূন্য নয়।
 * ⛔ শাখার দেয়াল: বিল হেডারে বাছা শাখার, দোকান দেখার শাখার ([[Customer::scopeInViewedBranch()]]); ডিলারের দেয়াল Customer-এর নিজের scope।
 * ⓘ শতাংশ পূর্ণসংখ্যায় (intdiv) — float নেই।
 */
final class OutletBoard
{
    public const MIN_OUTLETS = 3;

    public const LOOK_BACK_DAYS = 365;

    /** @var array<string, array{0: int, 1: int, 2: int}> চাবি => [ডিফল্ট, কম, বেশি] */
    public const SETTINGS = [
        'crm.outlet.quiet_days' => [30, 7, 365],
        'crm.outlet.gap_days' => [90, 30, 365],
        'crm.outlet.gap_pct' => [50, 10, 100],
    ];

    public function __construct(
        private readonly CustomerSalesFilters $sales,
        private readonly SettingsService $settings,
    ) {}

    public function setting(string $key): int
    {
        [$default, $low, $high] = self::SETTINGS[$key];

        return max($low, min($high, (int) $this->settings->get($key, $default)));
    }

    /** @param array<string, int> $values */
    public function save(array $values): void
    {
        foreach (self::SETTINGS as $key => [$default, $low, $high]) {
            $v = (int) ($values[$key] ?? $default);
            if ($v < $low || $v > $high) {
                throw new InvalidArgumentException("{$key} must be between {$low} and {$high}.");
            }
        }
        foreach (array_keys(self::SETTINGS) as $key) {
            $this->settings->set($key, (int) $values[$key]);
        }
    }

    /**
     * ⓘ বড় দোকানে প্রতি খোলায় এক বছরের হিসাব ভারী — ১০ মিনিট রাখা; চাবিতে কোম্পানি, দেখার শাখা, দিন, ভাষা আর তিন সেটিং,
     *   তাই এক শাখার ছবি আরেক শাখার মানুষ পান না, আর সেটিং বদলালে পুরনো ছবি ফেরে না।
     *
     * @return array<string, mixed>
     */
    public function board(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $user = auth()->user();
        $branches = $user instanceof \App\Models\User ? app(\App\Core\Services\DataScope::class)->viewBranchIds($user) : null;
        $knobs = array_map(fn (string $k): int => $this->setting($k), array_keys(self::SETTINGS));
        $key = 'crm-outlets:'.\App\Core\Support\CompanyContext::id().':'.md5((string) json_encode([$branches, $knobs, $user?->id])).':'
            .$today->toDateString().':'.app()->getLocale();

        return \Illuminate\Support\Facades\Cache::remember($key, now()->addMinutes(10), fn (): array => $this->build($today));
    }

    /**
     * @return array{on: bool, quiet: list<array{customer_id: int, last_on: string, days: int}>,
     *   dues: list<array{customer_id: int, bills: int, amount: string}>,
     *   gaps: list<array{customer_id: int, area_id: int, category_id: int, pct: int}>,
     *   categories: array<int, string>, areas: array<int, string>}
     */
    public function build(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $empty = ['on' => false, 'quiet' => [], 'dues' => [], 'gaps' => [], 'categories' => [], 'areas' => []];

        $last = $this->sales->lastBought($today->subDays(self::LOOK_BACK_DAYS)->toDateString(), $today->toDateString());
        if ($last === null) {
            return $empty;
        }
        $seen = $this->seen(array_column($last, 'customer_id'));

        $quietBefore = $today->subDays($this->setting('crm.outlet.quiet_days'))->toDateString();
        $quiet = [];
        foreach ($last as $r) {
            if (isset($seen[$r['customer_id']]) && $r['last_on'] < $quietBefore) {
                $quiet[] = $r + ['days' => (int) CarbonImmutable::parse($r['last_on'])->diffInDays($today)];
            }
        }
        usort($quiet, fn ($a, $b) => $b['days'] <=> $a['days'] ?: $a['customer_id'] <=> $b['customer_id']);

        $owed = $this->sales->overdueByCustomer($today->toDateString()) ?? [];
        $owedSeen = $this->seen(array_column($owed, 'customer_id'));
        $dues = array_values(array_filter($owed, fn (array $r): bool => isset($owedSeen[$r['customer_id']])));

        [$gaps, $categories, $areas] = $this->gaps($today);

        return ['on' => true, 'quiet' => $quiet, 'dues' => $dues, 'gaps' => $gaps, 'categories' => $categories, 'areas' => $areas];
    }

    /**
     * @return array{0: list<array{customer_id: int, area_id: int, category_id: int, pct: int}>, 1: array<int, string>, 2: array<int, string>}
     */
    private function gaps(CarbonImmutable $today): array
    {
        $rows = $this->sales->categoriesBought($today->subDays($this->setting('crm.outlet.gap_days'))->toDateString(), $today->toDateString()) ?? [];
        $ids = array_values(array_unique(array_column($rows, 'customer_id')));
        $customers = Customer::query()->inViewedBranch()->whereIn('customers.id', $ids ?: [0])
            ->with('location.parent.parent.parent.parent.parent.parent')->get();

        $areaOf = [];
        $areas = [];
        foreach ($customers as $c) {
            $node = $c->ladderNode(Location::TERRITORY) ?? $c->ladderNode(Location::AREA);
            if ($node !== null) {
                $areaOf[(int) $c->id] = (int) $node->id;
                $areas[(int) $node->id] = (string) (app()->getLocale() === 'bn' && $node->name_bn ? $node->name_bn : $node->name_en);
            }
        }

        $bought = [];
        $categories = [];
        foreach ($rows as $r) {
            if (! isset($areaOf[$r['customer_id']])) {
                continue;
            }
            $bought[$r['customer_id']][$r['category_id']] = true;
            $categories[$r['category_id']] ??= app()->getLocale() === 'bn' && $r['name_bn'] !== null ? $r['name_bn'] : $r['name_en'];
        }

        $outlets = [];
        foreach ($bought as $customerId => $_) {
            $outlets[$areaOf[$customerId]][] = $customerId;
        }

        $min = $this->setting('crm.outlet.gap_pct');
        $gaps = [];
        foreach ($outlets as $areaId => $members) {
            $n = count($members);
            if ($n < self::MIN_OUTLETS) {
                continue;
            }
            $count = [];
            foreach ($members as $m) {
                foreach (array_keys($bought[$m]) as $cat) {
                    $count[$cat] = ($count[$cat] ?? 0) + 1;
                }
            }
            foreach ($count as $cat => $k) {
                $pct = intdiv($k * 100, $n);
                if ($pct < $min || $k === $n) {
                    continue;
                }
                foreach ($members as $m) {
                    if (! isset($bought[$m][$cat])) {
                        $gaps[] = ['customer_id' => $m, 'area_id' => $areaId, 'category_id' => $cat, 'pct' => $pct];
                    }
                }
            }
        }
        usort($gaps, fn ($a, $b) => $b['pct'] <=> $a['pct'] ?: $a['customer_id'] <=> $b['customer_id'] ?: $a['category_id'] <=> $b['category_id']);

        return [$gaps, $categories, $areas];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function seen(array $ids): array
    {
        return array_fill_keys(Customer::query()->inViewedBranch()->whereIn('customers.id', array_values(array_unique($ids)) ?: [0])
            ->pluck('customers.id')->map(fn ($id) => (int) $id)->all(), true);
    }
}
