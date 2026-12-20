<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Modules\Crm\Models\CustomerHealthRow;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য-স্কোর আর হারানোর ঝুঁকি।
 *
 * ⛔ AI নয় — সাদা নিয়ম, প্রতিটি কাটা-যোগ কারণসহ পর্দায় (মালিকের বাঁধন, Document Intelligence-এর মতো)।
 * ⛔ কেনাবেচা আর বকেয়া পড়া হয় কোরের চুক্তি দিয়ে ([[CustomerSalesFilters]]) — বিক্রয় বা হিসাবের মডেল সরাসরি নয়;
 *   বিক্রয় বন্ধ থাকলে কেনাবেচার নিয়ম বসে না (মিথ্যা "কেনেননি" নয়)।
 * ⛔ গ্রাহক শাখা ধরে আলাদা সারি, তাই স্কোরও সেই সারির — শাখা মেশে না।
 *
 * ── নিয়ম (১০০ থেকে) ─────────────────────────────────────────────────────
 *   কেনা:   ৩০ দিনে কেনা ০ · ৩১–৬০ দিন চুপ −১০ · ৬১–১২০ −২৫ · ১২০-এর বেশি বা কখনো না −৪০
 *   ধারা:   শেষ ৯০ দিন আগের ৯০ দিনের অর্ধেক বা কম −২০ · ২৫% কম −১০ · ২৫% বেশি +৫
 *   বকেয়া:  মেয়াদ পেরোনো বিল ১–২টা −১০ · ৩+ −২০
 *   অভিযোগ: খোলা প্রতিটি −৫ (সর্বোচ্চ −১৫) · SLA পেরোনো খোলা অভিযোগ −১০
 *   জরিপ:   শেষ NPS ≤৬ −১৫ · ≥৯ +৫ · শেষ CSAT ≤২ −১০
 *   দল:     ৭৫+ ভালো · ৫০–৭৪ নজরে · ৫০-এর কম ঝুঁকিতে
 */
final class CustomerHealth
{
    public const BANDS = ['healthy', 'watch', 'at_risk'];

    /** এক রাতে এক কোম্পানির সর্বোচ্চ কতজন — পুরনো ছবি আগে */
    private const NIGHTLY_MOST = 5000;

    private const CHUNK = 500;

    public function __construct(private readonly CustomerSalesFilters $sales) {}

    /**
     * এক গ্রাহকের এখনকার স্কোর — পাতার জন্য, খাতায় লেখে না।
     *
     * @return array{score: int, band: string, reasons: list<array{code: string, points: int}>}
     */
    public function now(Customer $customer, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $overdue = $this->overdue($now, [(int) $customer->id]);

        return $this->signals(collect([(int) $customer->id]), (int) $customer->company_id, $now, $overdue)->map(fn (array $s) => $this->score($s))->first()
            ?? $this->score([]);
    }

    /** রাতের কাজ — কিনেছেন (৩৬৫ দিনে) বা খোলা অভিযোগ আছে এমন গ্রাহক; দল বদলালে দিনটা লেখা */
    public function run(int $companyId, CarbonImmutable $now): int
    {
        $year = $now->subDays(364)->toDateString();
        $ids = Customer::query()->withoutGlobalScopes()->where('customers.company_id', $companyId)->where('customers.is_active', true)
            ->where(function ($q) use ($year, $now, $companyId) {
                $q->whereExists(fn ($t) => $t->from('crm_tickets')->whereColumn('crm_tickets.customer_id', 'customers.id')->whereIn('crm_tickets.status', ['open', 'in_progress']))
                    ->orWhere(fn ($w) => $this->sales->boughtBetween($w, $year, $now->toDateString()))
                    /* ⓘ আগে সারি হয়েছে যাঁর — দুটোর কোনোটা না থাকলেও হালনাগাদ, নইলে পুরনো দলে আটকে থাকতেন (abos-64) */
                    ->orWhereExists(fn ($t) => $t->from('crm_customer_health as hh')->whereColumn('hh.customer_id', 'customers.id')->where('hh.company_id', $companyId));
            })
            ->leftJoin('crm_customer_health as h', fn ($j) => $j->on('h.customer_id', '=', 'customers.id')->where('h.company_id', $companyId))
            ->orderByRaw('h.computed_at IS NOT NULL')->orderBy('h.computed_at')->orderBy('customers.id')
            ->limit(self::NIGHTLY_MOST)->pluck('customers.id')->map(fn ($v) => (int) $v);

        $done = 0;
        /* ⓘ বকেয়া একবারই — আগে প্রতিটা টুকরোয় গোটা কোম্পানির বকেয়া মেলানো হত (abos-64) */
        $overdue = $this->overdue($now);
        foreach ($ids->chunk(self::CHUNK) as $chunk) {
            foreach ($this->signals($chunk->values(), $companyId, $now, $overdue) as $customerId => $signals) {
                $this->keep($companyId, $customerId, $signals['branch_id'] ?? null, $this->score($signals), $now);
                $done++;
            }
        }

        return $done;
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array{score: int, band: string, reasons: list<array{code: string, points: int}>}
     */
    public function score(array $s): array
    {
        $reasons = [];
        $add = function (string $code, int $points) use (&$reasons) {
            $reasons[] = ['code' => $code, 'points' => $points];
        };

        if (array_key_exists('s30', $s)) {
            match (true) {
                bccomp((string) $s['s30'], '0', 4) > 0 => null,
                bccomp((string) $s['s60'], '0', 4) > 0 => $add('quiet_30', -10),
                bccomp((string) $s['s120'], '0', 4) > 0 => $add('quiet_60', -25),
                bccomp((string) $s['s365'], '0', 4) > 0 => $add('quiet_120', -40),
                default => $add('no_purchase', -40),
            };
            $last = (string) $s['last90'];
            $prev = (string) $s['prev90'];
            if (bccomp($prev, '0', 4) > 0) {
                $ratio = bcdiv($last, $prev, 4);
                match (true) {
                    bccomp($ratio, '0.5', 4) <= 0 => $add('sales_halved', -20),
                    bccomp($ratio, '0.75', 4) <= 0 => $add('sales_down', -10),
                    bccomp($ratio, '1.25', 4) >= 0 => $add('sales_up', 5),
                    default => null,
                };
            }
        }
        $overdue = (int) ($s['overdue_bills'] ?? 0);
        if ($overdue >= 3) {
            $add('overdue_many', -20);
        } elseif ($overdue >= 1) {
            $add('overdue', -10);
        }
        $open = (int) ($s['open_tickets'] ?? 0);
        if ($open > 0) {
            $add('open_tickets', -5 * min($open, 3));
        }
        if ((int) ($s['breached'] ?? 0) > 0) {
            $add('sla_breached', -10);
        }
        if (isset($s['nps'])) {
            if ((int) $s['nps'] <= 6) {
                $add('detractor', -15);
            } elseif ((int) $s['nps'] >= 9) {
                $add('promoter', 5);
            }
        }
        if (isset($s['csat']) && (int) $s['csat'] <= 2) {
            $add('unhappy', -10);
        }

        $score = max(0, min(100, 100 + array_sum(array_column($reasons, 'points'))));

        return ['score' => $score, 'band' => $score >= 75 ? 'healthy' : ($score >= 50 ? 'watch' : 'at_risk'), 'reasons' => $reasons];
    }

    /**
     * গ্রাহক ধরে সংকেত — কয়েকটা কোয়েরিতে, সারিপ্রতি নয়।
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    /**
     * @param  list<int>|null  $customerIds
     * @return Collection<int, array{customer_id: int, bills: int, amount: string}>
     */
    private function overdue(CarbonImmutable $now, ?array $customerIds = null): Collection
    {
        return collect($this->sales->overdueByCustomer($now->toDateString(), $customerIds) ?? [])->keyBy('customer_id');
    }

    /** @param Collection<int, array{customer_id: int, bills: int, amount: string}> $overdue */
    private function signals(Collection $ids, int $companyId, CarbonImmutable $now, Collection $overdue): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }
        $today = $now->toDateString();
        $day = fn (int $back) => $now->subDays($back)->toDateString();
        $q = Customer::query()->withoutGlobalScopes()->where('customers.company_id', $companyId)->whereIn('customers.id', $ids->all())
            ->select(['customers.id', 'customers.branch_id']);
        $hasSales = $this->sales->salesTotal($today, $today) !== null;
        if ($hasSales) {
            $q->addSelect([
                's30' => $this->sales->salesTotal($day(29), $today),
                's60' => $this->sales->salesTotal($day(59), $today),
                's120' => $this->sales->salesTotal($day(119), $today),
                's365' => $this->sales->salesTotal($day(364), $today),
                'last90' => $this->sales->salesTotal($day(89), $today),
                'prev90' => $this->sales->salesTotal($day(179), $day(90)),
            ]);
        }
        $rows = $q->get()->keyBy('id');

        $tickets = Ticket::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereIn('customer_id', $ids->all())
            ->whereIn('status', ['open', 'in_progress'])
            ->selectRaw('customer_id, COUNT(*) as n, SUM(CASE WHEN resolve_due IS NOT NULL AND resolve_due < ? THEN 1 ELSE 0 END) as late', [$now->toDateTimeString()])
            ->groupBy('customer_id')->get()->keyBy('customer_id');
        $surveys = Survey::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereIn('customer_id', $ids->all())
            ->whereNotNull('answered_at')->whereNotNull('score')->orderBy('answered_at')->orderBy('id')->get(['customer_id', 'kind', 'score'])
            ->groupBy('customer_id');

        return $rows->mapWithKeys(function ($row) use ($hasSales, $overdue, $tickets, $surveys) {
            $id = (int) $row->id;
            $s = ['branch_id' => $row->branch_id !== null ? (int) $row->branch_id : null];
            if ($hasSales) {
                foreach (['s30', 's60', 's120', 's365', 'last90', 'prev90'] as $k) {
                    $s[$k] = (string) ($row->{$k} ?? '0');
                }
            }
            $s['overdue_bills'] = (int) ($overdue[$id]['bills'] ?? 0);
            $s['open_tickets'] = (int) ($tickets[$id]->n ?? 0);
            $s['breached'] = (int) ($tickets[$id]->late ?? 0);
            $answers = $surveys[$id] ?? collect();
            $nps = $answers->where('kind', 'nps')->last();
            $csat = $answers->where('kind', 'csat')->last();
            if ($nps !== null) {
                $s['nps'] = (int) $nps->score;
            }
            if ($csat !== null) {
                $s['csat'] = (int) $csat->score;
            }

            return [$id => $s];
        });
    }

    /** @param  array{score: int, band: string, reasons: list<array{code: string, points: int}>}  $result */
    private function keep(int $companyId, int $customerId, ?int $branchId, array $result, CarbonImmutable $now): void
    {
        $row = CustomerHealthRow::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customerId)->first();
        $changed = $row === null || $row->band !== $result['band'];
        $row ??= new CustomerHealthRow(['company_id' => $companyId, 'customer_id' => $customerId]);
        $row->fill([
            'branch_id' => $branchId,
            'score' => $result['score'],
            'previous_band' => $changed ? $row->band : $row->previous_band,
            'band' => $result['band'],
            'reasons' => $result['reasons'],
            'band_changed_at' => $changed ? $now : $row->band_changed_at,
            'computed_at' => $now,
        ])->save();
    }
}
