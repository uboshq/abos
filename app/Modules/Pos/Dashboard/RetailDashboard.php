<?php

declare(strict_types=1);

namespace App\Modules\Pos\Dashboard;

use App\Core\Dashboard\Viz\Card;
use App\Core\Dashboard\Viz\Svg;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockFacts;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ রিটেইল ড্যাশবোর্ড — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২ "ওকে, শুরু করো কাজ"; E:\ABOS\মালিকের-ফাইল\রিটেইল-ম্যানেজমেন্ট-নমুনা-১২-ডিসেম্বর, পর্দা ১)।
 *
 * "ফুল এইচডি স্ক্রিনটার মধ্যে গ্রাফ থাকবে শুধু … ৯টা বা ১২টা … গ্রাফের নিচে স্ক্রল করলে আজকের বিক্রি, বিল, লাভ, ড্রয়ার …"
 * তাই ১২টা চার্ট ([[Card]], [[Svg]] — অন্য ড্যাশবোর্ডের একই বোর্ড) আর নিচে সংখ্যার ঘর ([[Stat]])।
 *
 * ⓘ সংজ্ঞা আগের ঘর থেকে, নতুন নয়: বিক্রি = খাতায় বসা বিলের (total − tax − freight), ফেরত বাদ, লাভ = তার থেকে cost_of_goods
 *   ([[SalesCharts::profit()]]-এর হুবহু); পেমেন্ট = কাউন্টারের রসিদ ভাউচার (`origin` counter) তার instrument ধরে; স্টক
 *   [[StockFacts]]-এর। ⓘ মডেল দিয়ে পড়া — কোম্পানি আর দেখার শাখার দেয়াল নিজেই বসে।
 * ⛔ খরচ-লাভ কেবল `sales.cost.view`-এ, স্টক কেবল `inventory.stock.view`-এ, বিক্রি কেবল `sales.invoice.view`-এ — চাবি না থাকলে কার্ডটাই নেই।
 * ⓘ টাকা স্ট্রিং (bcmath); float কেবল আঁকার মাপে ([[Svg]])।
 */
final class RetailDashboard
{
    public const PERIODS = ['today', 'week', 'month', 'year'];

    /** র‍্যাঙ্কিংয়ে কয়টা সারি */
    private const RANKED = 6;

    private string $from;

    private string $to;

    public function __construct(
        public readonly string $period = 'today',
        public readonly ?int $cashier = null,
    ) {
        $today = Carbon::today();
        $this->to = $today->toDateString();
        $this->from = match ($period) {
            'week' => $today->copy()->subDays(6)->toDateString(),
            'month' => $today->copy()->startOfMonth()->toDateString(),
            'year' => $today->copy()->startOfYear()->toDateString(),
            default => $this->to,
        };
    }

    /** @return list<array<string, mixed>> */
    public function cards(): array
    {
        $user = auth()->user();
        $sales = (bool) $user?->can('sales.invoice.view');
        $cost = (bool) $user?->can('sales.cost.view');

        return array_values(array_filter([
            $sales ? $this->overTime() : null,
            $sales ? $this->trend($cost) : null,
            $sales ? $this->payments() : null,
            $sales ? $this->byCategory() : null,
            $sales ? $this->topProducts() : null,
            $sales ? $this->byCashier() : null,
            $user?->can('inventory.stock.view') ? $this->stock() : null,
            $sales ? $this->busyHours() : null,
            $sales ? $this->averageBill() : null,
            $sales ? $this->byBrand() : null,
            $sales ? $this->givenAway() : null,
            $user?->can('customer.view') ? $this->newCustomers() : null,
        ]));
    }

    /** @return list<Stat> */
    public function stats(): array
    {
        $user = auth()->user();
        if (! $user?->can('sales.invoice.view')) {
            return [];
        }

        $t = fn (string $key, array $with = []): string => (string) __('pos::dashboard.'.$key, $with);
        $sold = $this->sold($this->from, $this->to);
        $bills = $this->bills()->count();
        $average = $bills > 0 ? bcdiv($sold['sold'], (string) $bills, 4) : '0';
        $back = $this->returned($this->from, $this->to);
        $stats = [
            new Stat(label: $t('kpi_sales'), value: Money::format($sold['sold']), hint: $t('kpi_sales_hint'), tone: Stat::GOOD),
            new Stat(label: $t('kpi_bills'), value: (string) $bills, hint: $t('kpi_bills_hint')),
            new Stat(label: $t('kpi_average'), value: Money::format($average), hint: $t('kpi_average_hint')),
        ];

        if ($user->can('sales.cost.view')) {
            $stats[] = new Stat(label: $t('kpi_profit'), value: Money::format(bcsub($sold['sold'], $sold['cost'], 4)), hint: $t('kpi_profit_hint'),
                permission: 'sales.cost.view');
        }

        $stats[] = new Stat(label: $t('kpi_discount'), value: Money::format($this->discount()), hint: $t('kpi_discount_hint'), tone: Stat::WARN);
        $stats[] = new Stat(label: $t('kpi_returns'), value: Money::format($back), hint: $t('kpi_returns_hint'), tone: Stat::WARN);

        if ($user->can('inventory.stock.view')) {
            $low = app(StockFacts::class)->belowReorder();
            $stats[] = new Stat(label: $t('kpi_low_stock'), value: (string) $low, hint: $t('kpi_low_stock_hint'),
                tone: $low > 0 ? Stat::BAD : Stat::GOOD);
        }

        return $stats;
    }

    // ── চার্ট ─────────────────────────────────────────────────────────────

    /** ১ — সময় ধরে বিক্রি: আজ ঘণ্টায়, সপ্তাহ/মাস দিনে, বছর মাসে; এখনকার ঘরটা সবুজ */
    private function overTime(): array
    {
        [$expr, $keys, $labels, $now] = $this->buckets();
        $rows = $this->bills()->selectRaw("{$expr} as b, COALESCE(SUM(total - tax - freight_charge), 0) as v")
            ->groupBy('b')->toBase()->pluck('v', 'b');
        $values = array_map(fn ($k) => (string) ($rows[$k] ?? '0'), $keys);

        return Card::make($this->t('over_time_'.$this->period), 'bars', [
            'v' => array_map('floatval', $values),
            'l' => $labels,
            'top' => array_map(fn (string $v) => $v === '0' ? '' : Svg::short((float) $v), $values),
            'colors' => array_map(fn (int $i) => $i === $now ? '#15a36a' : '#2160d8', array_keys($keys)),
        ], value: $this->short($this->sum($values)), sub: $this->t('over_time_sub'), href: route('sales.invoice.index'));
    }

    /** ২ — ৩০ দিনের বিক্রি (রেখা) আর লাভ (ড্যাশ, চাবি থাকলে) — সময় বদলালেও ৩০ দিন, ধারা দেখানোই কাজ */
    private function trend(bool $cost): array
    {
        $from = Carbon::today()->subDays(29);
        $rows = $this->bills($from->toDateString(), $this->to)
            ->selectRaw('trx_date as d, COALESCE(SUM(total - tax - freight_charge), 0) as v, COALESCE(SUM(total - tax - freight_charge - cost_of_goods), 0) as p')
            ->groupBy('d')->toBase()->get()->keyBy(fn ($r) => Carbon::parse($r->d)->toDateString());
        $days = array_map(fn (int $i) => $from->copy()->addDays($i)->toDateString(), range(0, 29));
        $data = [
            'v' => array_map(fn ($d) => (float) ($rows[$d]->v ?? 0), $days),
            'l' => array_map(fn ($i) => $i % 7 === 0 || $i === 29 ? Carbon::parse($days[$i])->format('j M') : '', range(0, 29)),
            'area' => true,
        ];
        $legend = [['#2160d8', $this->t('trend_sales')]];
        if ($cost) {
            $data['v2'] = array_map(fn ($d) => (float) ($rows[$d]->p ?? 0), $days);
            $legend[] = ['#15a36a', $this->t('trend_profit')];
        }

        return Card::make($this->t('trend'), 'line', $data, sub: $this->t('trend_sub'), legend: $legend, href: route('sales.invoice.index'));
    }

    /** ৩ — পেমেন্টের ধরন: কাউন্টারের রসিদ ভাউচার instrument ধরে; বিলের বাকি অংশ "বাকি" */
    private function payments(): array
    {
        $rows = Voucher::query()->posted()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)
            ->whereBetween('trx_date', [$this->from, $this->to])
            ->when($this->cashier, fn ($q) => $q->where('created_by', $this->cashier))
            ->selectRaw("COALESCE(instrument, 'other') as k, COALESCE(SUM(amount), 0) as v")->groupBy('k')->toBase()->pluck('v', 'k');
        $paid = $this->sum(array_map('strval', $rows->all()));
        $billed = $this->bills()->sum('total');
        $credit = bccomp((string) $billed, $paid, 4) > 0 ? bcsub((string) $billed, $paid, 4) : '0';
        $colours = ['cash' => '#15a36a', 'card' => '#2160d8', 'mfs' => '#d6336c', 'transfer' => '#7048e8', 'cheque' => '#0ca5b0', 'deposit' => '#f08c00'];
        $parts = [];
        foreach ($rows as $k => $v) {
            $parts[] = [__('pos::dashboard.pay_'.(isset($colours[$k]) ? $k : 'other')), (float) $v, $colours[$k] ?? '#94a3b8'];
        }
        if (bccomp($credit, '0', 4) > 0) {
            $parts[] = [$this->t('pay_credit'), (float) $credit, '#e8590c'];
        }

        return Card::make($this->t('payments'), 'donut', ['p' => $parts, 'c' => $this->short((string) $billed), 'cs' => $this->t('payments_centre')],
            sub: $this->t('payments_sub'), legend: array_map(fn ($p) => [$p[2], $p[0]], $parts));
    }

    /** ৪ — ক্যাটাগরি ধরে বিক্রি */
    private function byCategory(): array
    {
        return $this->ranked('by_category', 'category_id', fn (array $ids) => ProductCategory::query()->whereIn('id', $ids)
            ->get()->mapWithKeys(fn ($c) => [$c->id => $this->named($c)]), '#2160d8');
    }

    /** ১০ — ব্র্যান্ড ধরে বিক্রি (ডোনাট, প্রথম পাঁচ আর বাকি সব) */
    private function byBrand(): array
    {
        $rows = $this->lineTotals('brand_id');
        $names = Brand::query()->whereIn('id', array_filter(array_keys($rows)))->get()->mapWithKeys(fn ($b) => [$b->id => $this->named($b)]);
        $palette = ['#e8590c', '#2160d8', '#f08c00', '#0ca5b0', '#7048e8'];
        $parts = [];
        $rest = '0';
        $i = 0;
        foreach ($rows as $id => $amount) {
            if ($i < 5 && $id !== 0) {
                $parts[] = [$names[$id] ?? '—', (float) $amount, $palette[$i++]];
            } else {
                $rest = bcadd($rest, (string) $amount, 4);
            }
        }
        if (bccomp($rest, '0', 4) > 0) {
            $parts[] = [$this->t('others'), (float) $rest, '#94a3b8'];
        }

        return Card::make($this->t('by_brand'), 'donut', ['p' => $parts, 'c' => $this->short($this->sum(array_map('strval', $rows))), 'cs' => ''],
            sub: $this->t('period_'.$this->period), legend: array_map(fn ($p) => [$p[2], $p[0]], $parts));
    }

    /** ৫ — সেরা পণ্য, টাকায় */
    private function topProducts(): array
    {
        return $this->ranked('top_products', 'id', fn (array $ids) => Product::query()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Product $p) => [$p->id => $p->name()]), '#7048e8');
    }

    /** ৬ — ক্যাশিয়ার ধরে বিক্রি (যিনি বিল কেটেছেন) */
    private function byCashier(): array
    {
        $rows = $this->bills()->selectRaw('created_by as k, COALESCE(SUM(total - tax - freight_charge), 0) as v')
            ->groupBy('k')->orderByDesc('v')->limit(self::RANKED)->toBase()->pluck('v', 'k')->all();
        $names = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereIn('id', array_keys($rows))->pluck('name', 'id');

        return Card::make($this->t('by_cashier'), 'hbars', [
            'v' => array_map('floatval', array_values($rows)),
            'l' => array_map(fn ($id) => (string) ($names[$id] ?? '—'), array_keys($rows)),
            'color' => '#0ca5b0',
        ], sub: $this->t('period_'.$this->period));
    }

    /** ৭ — স্টকের অবস্থা: শেষ, সীমার নিচে, ঠিক আছে ([[StockFacts]]-এর একই সংজ্ঞা) */
    private function stock(): array
    {
        $facts = app(StockFacts::class);
        $out = $facts->outOfStock();
        $low = max(0, $facts->belowReorder() - $out);
        $all = Product::query()->where('is_active', true)->count();
        $ok = max(0, $all - $low - $out);
        $parts = [[$this->t('stock_ok'), $ok, '#15a36a'], [$this->t('stock_low'), $low, '#f08c00'], [$this->t('stock_out'), $out, '#c0262d']];

        return Card::make($this->t('stock'), 'donut', ['p' => $parts, 'c' => (string) $all, 'cs' => $this->t('stock_centre')],
            sub: $this->t('stock_sub'), legend: array_map(fn ($p) => [$p[2], $p[0]], $parts), href: route('inventory.stock.index'));
    }

    /** ৮ — সপ্তাহের দিন × ঘণ্টা: কখন ভিড় (শেষ ২৮ দিনের বিল-সংখ্যা) */
    private function busyHours(): array
    {
        $rows = $this->bills(Carbon::today()->subDays(27)->toDateString(), $this->to)
            ->selectRaw('DAYOFWEEK(created_at) as d, HOUR(created_at) as h, COUNT(*) as n')->groupBy('d', 'h')->toBase()->get();
        $hours = range(10, 21);
        $grid = [];
        foreach ($rows as $r) {
            $grid[(int) $r->d][(int) $r->h] = (int) $r->n;
        }
        // ⓘ শনিবার থেকে (বাংলাদেশের সপ্তাহ); MySQL DAYOFWEEK: রবি = ১ … শনি = ৭
        $days = [7, 1, 2, 3, 4, 5, 6];

        return Card::make($this->t('busy'), 'heat', [
            'rows' => array_map(fn ($d) => $this->t('day_'.$d), $days),
            'cols' => array_map(fn ($h) => (string) ($h > 12 ? $h - 12 : $h), $hours),
            'v' => array_map(fn ($d) => array_map(fn ($h) => $grid[$d][$h] ?? 0, $hours), $days),
            'color' => '#2160d8',
        ], sub: $this->t('busy_sub'));
    }

    /** ৯ — গড় বিল, ৩০ দিন */
    private function averageBill(): array
    {
        $from = Carbon::today()->subDays(29);
        $rows = $this->bills($from->toDateString(), $this->to)
            ->selectRaw('trx_date as d, COALESCE(SUM(total - tax - freight_charge), 0) as v, COUNT(*) as n')
            ->groupBy('d')->toBase()->get()->keyBy(fn ($r) => Carbon::parse($r->d)->toDateString());
        $days = array_map(fn (int $i) => $from->copy()->addDays($i)->toDateString(), range(0, 29));

        return Card::make($this->t('average'), 'line', [
            'v' => array_map(fn ($d) => isset($rows[$d]) && (int) $rows[$d]->n > 0 ? (float) $rows[$d]->v / (int) $rows[$d]->n : 0.0, $days),
            'l' => array_map(fn ($i) => $i % 14 === 0 || $i === 29 ? Carbon::parse($days[$i])->format('j M') : '', range(0, 29)),
            'color' => '#7048e8',
        ], sub: $this->t('trend_sub'));
    }

    /** ১১ — যা ছেড়ে দেওয়া হল: ছাড়, ফেরত, বাতিল বিল */
    private function givenAway(): array
    {
        $cancelled = (string) SalesInvoice::query()->where('status', DocumentStatus::CANCELLED)
            ->whereBetween('trx_date', [$this->from, $this->to])
            ->when($this->cashier, fn ($q) => $q->where('created_by', $this->cashier))->sum('total');
        $values = [$this->discount(), $this->returned($this->from, $this->to), $cancelled];

        return Card::make($this->t('given_away'), 'hbars', [
            'v' => array_map('floatval', $values),
            'l' => [$this->t('kpi_discount'), $this->t('kpi_returns'), $this->t('cancelled')],
            'color' => '#d6336c',
        ], value: $this->short($this->sum($values)), sub: $this->t('period_'.$this->period));
    }

    /** ১২ — নতুন গ্রাহক, দিনে (শেষ ৭ দিন) — এই শাখার নিজের গ্রাহক (মালিক: প্রতি শাখায় আলাদা আইডি) */
    private function newCustomers(): array
    {
        $from = Carbon::today()->subDays(6);
        $rows = Customer::query()->inViewedBranch()->where('created_at', '>=', $from->copy()->startOfDay())
            ->selectRaw('DATE(created_at) as d, COUNT(*) as n')->groupBy('d')->toBase()->pluck('n', 'd');
        $days = array_map(fn (int $i) => $from->copy()->addDays($i), range(0, 6));

        return Card::make($this->t('new_customers'), 'bars', [
            'v' => array_map(fn (Carbon $d) => (float) ($rows[$d->toDateString()] ?? 0), $days),
            'l' => array_map(fn (Carbon $d) => $this->t('day_'.(($d->dayOfWeekIso % 7) + 1)), $days),
            'colors' => array_map(fn (int $i) => $i === 6 ? '#15a36a' : '#7048e8', range(0, 6)),
        ], value: (string) array_sum($rows->all()), sub: $this->t('new_customers_sub'), href: route('customer.index'));
    }

    // ── সহায়ক ────────────────────────────────────────────────────────────

    /** খাতায় বসা বিল, এই সময়ের (আর ক্যাশিয়ার বাছা থাকলে তাঁর) */
    private function bills(?string $from = null, ?string $to = null): Builder
    {
        return SalesInvoice::query()->posted()
            ->whereBetween('trx_date', [$from ?? $this->from, $to ?? $this->to])
            ->when($this->cashier, fn ($q) => $q->where('created_by', $this->cashier));
    }

    /** @return array{sold: string, cost: string} বিক্রি (ভ্যাট, ভাড়া, ফেরত বাদ) আর তার খরচ — [[SalesCharts::profit()]]-এর মাপ */
    private function sold(string $from, string $to): array
    {
        $row = $this->bills($from, $to)->selectRaw('COALESCE(SUM(total - tax - freight_charge), 0) as sold, COALESCE(SUM(cost_of_goods), 0) as cost')
            ->toBase()->first();
        $back = SalesReturn::query()->posted()->whereBetween('trx_date', [$from, $to])
            ->when($this->cashier, fn ($q) => $q->where('created_by', $this->cashier))
            ->selectRaw('COALESCE(SUM(total - tax), 0) as sold, COALESCE(SUM(cost_of_goods), 0) as cost')->toBase()->first();

        return [
            'sold' => bcsub((string) ($row->sold ?? '0'), (string) ($back->sold ?? '0'), 4),
            'cost' => bcsub((string) ($row->cost ?? '0'), (string) ($back->cost ?? '0'), 4),
        ];
    }

    private function returned(string $from, string $to): string
    {
        return (string) SalesReturn::query()->posted()->whereBetween('trx_date', [$from, $to])
            ->when($this->cashier, fn ($q) => $q->where('created_by', $this->cashier))->sum(DB::raw('total - tax'));
    }

    private function discount(): string
    {
        return (string) $this->bills()->sum('discount');
    }

    /**
     * পণ্যের ঘর ধরে বিলের সারির টাকা (বড়টা আগে) — বিলগুলো আগে বাছা হয় মডেল দিয়ে, তাই কোম্পানি-শাখার দেয়াল বিলেরই।
     *
     * @return array<int, string>
     */
    private function lineTotals(string $productColumn): array
    {
        $ids = $this->bills()->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        return SalesInvoiceLine::query()->whereIn('sal_invoice_lines.sales_invoice_id', $ids)
            ->join('inv_products', 'inv_products.id', '=', 'sal_invoice_lines.product_id')
            ->selectRaw("COALESCE(inv_products.{$productColumn}, 0) as k, COALESCE(SUM(sal_invoice_lines.amount), 0) as v")
            ->groupBy('k')->orderByDesc('v')->toBase()->pluck('v', 'k')
            ->map(fn ($v) => (string) $v)->all();
    }

    /** @param \Closure(list<int>): Collection<int, string> $names */
    private function ranked(string $key, string $column, \Closure $names, string $colour): array
    {
        $rows = array_slice($this->lineTotals($column), 0, self::RANKED, true);
        $named = $names(array_values(array_filter(array_keys($rows))));

        return Card::make($this->t($key), 'hbars', [
            'v' => array_map('floatval', array_values($rows)),
            'l' => array_map(fn ($id) => (string) ($named[$id] ?? $this->t('none')), array_keys($rows)),
            'color' => $colour,
        ], sub: $this->t('period_'.$this->period));
    }

    /** @return array{0: string, 1: list<string>, 2: list<string>, 3: int} SQL-এর ঘর, ঘরের চাবি, নিচের নাম, এখনকার ঘর */
    private function buckets(): array
    {
        $today = Carbon::today();

        return match ($this->period) {
            'today' => ['HOUR(created_at)', array_map('strval', range(9, 22)),
                array_map(fn ($h) => (string) ($h > 12 ? $h - 12 : $h), range(9, 22)), max(0, min(13, (int) now()->format('G') - 9))],
            'week' => ["DATE_FORMAT(trx_date, '%Y-%m-%d')", array_map(fn ($i) => $today->copy()->subDays(6 - $i)->toDateString(), range(0, 6)),
                array_map(fn ($i) => $this->t('day_'.(($today->copy()->subDays(6 - $i)->dayOfWeekIso % 7) + 1)), range(0, 6)), 6],
            'month' => ["DATE_FORMAT(trx_date, '%Y-%m-%d')", array_map(fn ($i) => $today->copy()->startOfMonth()->addDays($i)->toDateString(), range(0, $today->day - 1)),
                array_map(fn ($i) => $i % 5 === 0 ? (string) ($i + 1) : '', range(0, $today->day - 1)), $today->day - 1],
            default => ["DATE_FORMAT(trx_date, '%Y-%m')", array_map(fn ($m) => $today->copy()->month($m)->format('Y-m'), range(1, $today->month)),
                array_map(fn ($m) => $today->copy()->month($m)->translatedFormat('M'), range(1, $today->month)), $today->month - 1],
        };
    }

    private function named(object $row): string
    {
        $bn = app()->getLocale() === 'bn' ? ($row->name_bn ?? null) : null;

        return (string) (filled($bn) ? $bn : $row->name_en);
    }

    /** @param list<string> $values */
    private function sum(array $values): string
    {
        return array_reduce($values, fn (string $s, string $v) => bcadd($s, $v, 4), '0');
    }

    private function short(string $amount): string
    {
        return '৳ '.Svg::short((int) Money::round($amount, 0));
    }

    private function t(string $key): string
    {
        return (string) __('pos::dashboard.'.$key);
    }
}
