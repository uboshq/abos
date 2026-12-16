<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\DocumentStatus;
use App\Modules\Crm\Models\CustomerStanding;
use App\Modules\Crm\Models\CustomerTier;
use App\Modules\Crm\Models\StandingMove;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * গ্রাহককে স্তরের সিঁড়িতে বসানো (CRM ধাপ C1; NEXUS CrmCustomerKinds, V845)।
 *
 * ⭐ নিয়ম:
 *  - প্রতিটা ধাপের নিজের মাপের সময় (`months`)। সেই সময়ে গ্রাহকের পাকা বিলের মোট টাকা আর বিলের সংখ্যা মাপা হয়।
 *  - দুটো শর্তই পূরণ হলে ধাপটা পাওয়া যায়। যে সবচেয়ে ওপরের ধাপ (সবচেয়ে ছোট rank) পাওয়া যায়, গ্রাহক সেখানে বসে।
 *    কোনোটাই না পেলে স্তর থাকে না।
 *  - হাতে বসানো (pinned) স্তর রাতের হিসাবে বদলায় না, যতক্ষণ না কেউ ছেড়ে দেয় ([[unpin()]])।
 *  - প্রতিটা বদল [[StandingMove]]-এ লেখা থাকে: কে বা কোন নিয়ম, কবে, কোন অঙ্কে।
 *
 * ⛔ শাখার নিয়ম: বিল মাপা হয় এই গ্রাহক-ID ধরে। অন্য শাখায় একই মানুষের বিল যোগ হয় না।
 * ⓘ মাপ শুধু পাকা বিল (DocumentStatus::POSTED)। খসড়া আর বাতিল ধরা হয় না।
 * ⭐ শুধু-CRM সংস্করণে (বিক্রি বন্ধ) রাতের বসানো কিছু বদলায় না — বিল না-দেখা মানে বিল শূন্য নয়, তাই কাউকে নামানো হয়
 *   না। হাতে বসানো আর ছাড়া চলে।
 */
final class TierPlacement
{
    public function __construct(private readonly ModulesOn $modules) {}

    /**
     * এখনকার কোম্পানির সব গ্রাহককে বসায় (রাতের কাজ)। ফেরত দেয় কতজনের স্তর বদলাল।
     */
    public function placeAll(?CarbonImmutable $today = null): int
    {
        if (! $this->modules->on('sales')) {
            return 0;
        }
        $today ??= CarbonImmutable::today();
        $tiers = $this->ladder();

        /* যাঁদের আগে স্তর ছিল (হাতে বসানো নয়), তাঁরাও দেখা হয় — বিক্রি থেমে গেলে নেমে যাবেন। */
        $ids = CustomerStanding::query()->where('tier_pinned', false)->whereNotNull('tier_id')->pluck('customer_id');

        $figures = [];
        foreach ($tiers->pluck('months')->unique() as $months) {
            $figures[$months] = $this->figures($today, (int) $months);
            $ids = $ids->merge(array_keys($figures[$months]));
        }

        $moved = 0;
        foreach ($ids->unique()->chunk(500) as $chunk) {
            $customers = Customer::query()->whereIn('id', $chunk->all())->get();
            foreach ($customers as $customer) {
                $moved += $this->settle($customer, $tiers, $figures, $today) ? 1 : 0;
            }
        }

        return $moved;
    }

    /** ⓘ একজন গ্রাহককে এখনই মাপা (যেমন বিল পাকা হওয়ার পর)। ফেরত দেয় স্তর বদলাল কিনা। */
    public function placeOne(Customer $customer, ?CarbonImmutable $today = null): bool
    {
        if (! $this->modules->on('sales')) {
            return false;
        }
        $today ??= CarbonImmutable::today();
        $tiers = $this->ladder();
        $figures = [];
        foreach ($tiers->pluck('months')->unique() as $months) {
            $figures[$months] = $this->figures($today, (int) $months, (int) $customer->getKey());
        }

        return $this->settle($customer, $tiers, $figures, $today);
    }

    /** ⭐ মানুষের হাতে স্তর বসানো; রাতের হিসাব এরপর এঁকে ছোঁয় না। */
    public function pin(Customer $customer, CustomerTier $tier, ?string $note = null, ?int $by = null): void
    {
        DB::transaction(function () use ($customer, $tier, $note, $by) {
            $standing = $this->standingOf($customer);
            $from = $standing->tier_id;
            $standing->fill(['tier_id' => $tier->getKey(), 'tier_pinned' => true]);
            if ($from !== $tier->getKey()) {
                $standing->tier_since = CarbonImmutable::today();
            }
            $standing->save();
            $this->move($customer, $from, (int) $tier->getKey(), false, true, $standing, $note, $by);
        });
    }

    /** ⓘ হাতে বসানো স্তর ছেড়ে দেওয়া; সঙ্গে সঙ্গে নিয়মে আবার মাপা হয়। */
    public function unpin(Customer $customer, ?string $note = null, ?int $by = null): void
    {
        DB::transaction(function () use ($customer, $note, $by) {
            $standing = $this->standingOf($customer);
            if (! $standing->tier_pinned) {
                return;
            }
            $standing->tier_pinned = false;
            $standing->save();
            $this->move($customer, $standing->tier_id, $standing->tier_id, false, false, $standing, $note, $by);
        });

        $this->placeOne($customer);
    }

    /** ⭐ কোন ধাপ পাওয়া যায় — সবচেয়ে ওপরেরটা (rank ছোট), নইলে null। */
    public function bestTier(Collection $tiers, array $figures, int $customerId): ?CustomerTier
    {
        foreach ($tiers as $tier) {
            [$sales, $bills] = $figures[$tier->months][$customerId] ?? ['0', 0];
            if (bccomp((string) $sales, (string) $tier->min_sales, 4) >= 0 && $bills >= $tier->min_bills
                && (bccomp((string) $sales, '0', 4) > 0 || $bills > 0)) {
                return $tier;
            }
        }

        return null;
    }

    /** @return Collection<int, CustomerTier> */
    private function ladder(): Collection
    {
        return CustomerTier::query()->where('is_active', true)->orderBy('rank')->orderBy('id')->get();
    }

    /**
     * `months` মাসের পাকা বিল: customer_id => [মোট টাকা, বিলের সংখ্যা]।
     *
     * @return array<int, array{0: string, 1: int}>
     */
    private function figures(CarbonImmutable $today, int $months, ?int $customerId = null): array
    {
        $since = $today->subMonthsNoOverflow($months)->addDay()->toDateString();

        $rows = SalesInvoice::query()
            ->whereIn('status', DocumentStatus::POSTED)
            ->whereNotNull('customer_id')
            ->whereBetween('trx_date', [$since, $today->toDateString()])
            ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
            ->groupBy('customer_id')
            ->reorder()
            ->get([DB::raw('customer_id'), DB::raw('SUM(total) as sales'), DB::raw('COUNT(*) as bills')]);

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->customer_id] = [(string) $row->sales, (int) $row->bills];
        }

        return $out;
    }

    private function settle(Customer $customer, Collection $tiers, array $figures, CarbonImmutable $today): bool
    {
        return DB::transaction(function () use ($customer, $tiers, $figures, $today) {
            $standing = $this->standingOf($customer);
            if ($standing->tier_pinned) {
                return false;
            }

            $id = (int) $customer->getKey();
            $best = $this->bestTier($tiers, $figures, $id);
            $to = $best?->getKey();
            [$sales, $bills] = $best !== null ? ($figures[$best->months][$id] ?? ['0', 0]) : ['0', 0];
            $from = $standing->tier_id;

            $standing->fill(['sales' => $sales, 'bills' => $bills, 'measured_on' => $today->toDateString()]);
            if ($from === $to) {
                $standing->save();

                return false;
            }

            $standing->fill(['tier_id' => $to, 'tier_since' => $to === null ? null : $today->toDateString()]);
            $standing->save();
            $this->move($customer, $from, $to, true, false, $standing, null, null);

            return true;
        });
    }

    private function standingOf(Customer $customer): CustomerStanding
    {
        return CustomerStanding::query()->lockForUpdate()->firstOrNew(['customer_id' => $customer->getKey()]);
    }

    private function move(Customer $customer, ?int $from, ?int $to, bool $byRule, bool $pinned, CustomerStanding $standing, ?string $note, ?int $by): void
    {
        StandingMove::query()->create([
            'customer_id' => $customer->getKey(),
            'from_tier_id' => $from,
            'to_tier_id' => $to,
            'by_rule' => $byRule,
            'pinned' => $pinned,
            'sales' => $standing->sales,
            'bills' => $standing->bills,
            'note' => $note,
            'moved_at' => CarbonImmutable::now(),
            'moved_by' => $byRule ? null : ($by ?? auth()->id()),
        ]);
    }
}
