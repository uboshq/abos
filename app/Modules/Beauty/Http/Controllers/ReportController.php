<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Dashboard\Breakdown;
use App\Core\Engines\Dashboard\DateRange;
use App\Core\Engines\Dashboard\Series;
use App\Core\Services\DataScope;
use App\Core\Services\ListExport;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Reports\BeautyPrepaidReports;
use App\Modules\Beauty\Reports\BeautyReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B5 — রিপোর্টের এক পাতা, চার ভাগ (CO, ১৯ ডিসেম্বর ২০২৬): ড্যাশবোর্ড (চার্টে), কর্মী ধরে, সেবা ধরে, প্যাকেজ/ওয়ালেটের দায়।
 * ⓘ শাখা আর তারিখের ছাঁকনি; শাখা কেবল দেয়ালের ভেতরের ([[DataScope::idsFor()]]) — বাইরের শাখা চাইলে ৪২২।
 * ⓘ Excel/CSV আর ছাপা: যে ভাগ খোলা, তার টেবিলটাই কেন্দ্রীয় রপ্তানিতে যায় ([[ListExport]], `?export=xlsx|csv|print`) — পর্দার একই সংখ্যা।
 */
final class ReportController extends Controller implements HasMiddleware
{
    public const TABS = ['overview', 'staff', 'services', 'prepaid', 'guests', 'nudges', 'liability', 'expiry'];

    /** ⓘ এই ভাগগুলো "অমুক দিন পর্যন্ত" — সময়ের শুরু নেই (দায়, মেয়াদ, অতিথির জীবনভর মূল্য) */
    public const AS_ON_TABS = ['guests', 'liability', 'expiry'];

    /** ⓘ খাতার সাথে মেলানো দায় আর মেয়াদ — আলাদা চাবি (`beauty.report.prepaid`), হিসাবের লোকের জন্য */
    public const PREPAID_TABS = ['liability', 'expiry'];

    public const PREPAID_KEY = 'beauty.report.prepaid';

    /** ⓘ একবারে সর্বোচ্চ এক বছরের একটু বেশি — বড় সময়ে প্রশ্নগুলো ভারী */
    private const MAX_DAYS = 366;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:beauty.report.view')];
    }

    public function __invoke(Request $request, BeautyReports $reports, BeautyPrepaidReports $books, DataScope $scope): View
    {
        // the prepaid tabs (liability, expiry) have their own key - the menu offers them to its holder; every other tab
        // needs the report key (Architecture: the menu asks what the route asks)
        $this->authorize(in_array((string) $request->query('tab'), self::PREPAID_TABS, true) ? 'beauty.report.prepaid' : 'beauty.report.view');
        $reach = $scope->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))
            ->orderBy('name_en')->get();

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'branch' => ['nullable', 'integer', Rule::in($options->pluck('id')->all())],
            'tab' => ['nullable', Rule::in(self::TABS)],
        ]);

        $to = filled($data['to'] ?? null) ? CarbonImmutable::parse((string) $data['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = filled($data['from'] ?? null) ? CarbonImmutable::parse((string) $data['from'])->startOfDay() : $to->subDays(29)->startOfDay();
        if ($from->greaterThan($to) || $from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->subDays(29)->startOfDay();
        }

        $branch = filled($data['branch'] ?? null) ? (int) $data['branch'] : null;
        $branches = $branch !== null ? [$branch] : $reach;
        $tab = (string) ($data['tab'] ?? 'overview');
        $range = DateRange::label($from, $to);

        $named = $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
        $view = [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from, 'to' => $to, 'range' => $range,
            'tab' => $tab,
            'branch' => $branch,
            'branches' => $named,
            // ⭐ ABOS-এর ছাঁকনির প্যানেল (রিপোর্ট মোড) — শাখা আর তারিখের পরিসর; চাবি আগের মতোই (`branch`, `from`/`to`), পুরনো লিংক খোলে
            'filters' => \App\Core\ListFilter\Facets::panel(array_values(array_filter([
                count($named) > 1 ? \App\Core\ListFilter\Facets::pick('branch', __('beauty::report.branch'), $named, __('beauty::report.all_branches'))->look('blue', '🏬') : null,
                \App\Core\ListFilter\Facets::dates(__('beauty::report.dates')),
            ])), $request, ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
        ];

        $branchName = $branch !== null ? (string) ($view['branches'][$branch] ?? '') : (string) __('beauty::report.all_branches');

        if ($tab === 'staff') {
            $rows = $reports->staff($from, $to, $branches);
            $view['sort'] = $this->sortRows($rows, $request, ['revenue' => ['revenue', true], 'name' => ['name', false], 'services' => ['services', true], 'utilisation' => ['utilisation', true]]);
            $this->capture(__('beauty::report.tab.staff'), $range, $branchName, $this->staffTable($rows));

            return view('beauty::report.index', [...$view, 'rows' => $rows, 'totals' => $this->totals($rows, ['service', 'product', 'revenue'])]);
        }

        if ($tab === 'services') {
            $rows = $reports->services($from, $to, $branches);
            $view['sort'] = $this->sortRows($rows, $request, ['revenue' => ['revenue', true], 'name' => ['name', false], 'done' => ['done', true], 'profit' => ['profit', true]]);
            $this->capture(__('beauty::report.tab.services'), $range, $branchName, $this->servicesTable($rows));

            return view('beauty::report.index', [...$view, 'rows' => $rows, 'totals' => $this->totals($rows, ['revenue', 'cost', 'profit'])]);
        }

        if ($tab === 'liability') {
            $rows = $books->liability($to, $branches);
            $view['sort'] = $this->sortRows($rows, $request, ['branch' => ['branch', false], 'open' => ['open', true], 'diff_packages' => ['diff_packages', true]]);
            $this->capture(__('beauty::report.tab.liability'), __('beauty::report.as_on', ['day' => $to->format('d/m/Y')]), $branchName, $this->liabilityTable($rows));

            return view('beauty::report.index', [...$view, 'rows' => $rows,
                'totals' => $this->totals($rows, ['package', 'membership', 'wallet', 'gift', 'open', 'ledger_packages', 'ledger_wallets', 'diff_packages', 'diff_wallets'])]);
        }

        if ($tab === 'expiry') {
            $lists = $books->expiry($to, $branches);
            $sorts = ['day' => ['day', false], 'left' => ['left', true], 'customer' => ['customer', false]];
            $view['sort'] = $this->sortRows($lists['soon'], $request, $sorts);
            $this->sortRows($lists['gone'], $request, $sorts);
            $this->capture(__('beauty::report.tab.expiry'), __('beauty::report.as_on', ['day' => $to->format('d/m/Y')]), $branchName, $this->expiryTable($lists));

            return view('beauty::report.index', [...$view, 'rows' => [...$lists['soon'], ...$lists['gone']], 'soon' => $lists['soon'], 'gone' => $lists['gone'],
                'totals' => ['soon' => $this->totals($lists['soon'], ['left'])['left'], 'gone' => $this->totals($lists['gone'], ['left'])['left']]]);
        }

        if ($tab === 'guests') {
            $rows = $this->named($reports->guests($to, $branches));
            $view['sort'] = $this->sortRows($rows, $request, ['value' => ['value', true], 'visits' => ['visits', true], 'last' => ['last', true], 'customer' => ['customer', false]]);
            $this->capture(__('beauty::report.tab.guests'), __('beauty::report.as_on', ['day' => $to->format('d/m/Y')]), $branchName, $this->guestsTable($rows));

            return view('beauty::report.index', [...$view, 'rows' => $rows, 'totals' => $this->totals($rows, ['bills', 'returns', 'prepaid', 'value'])]);
        }

        // ⭐ B4 — তাগিদের ফল ([[BeautyReports::nudges()]])
        if ($tab === 'nudges') {
            $rows = $reports->nudges($from, $to, $branches);
            $view['sort'] = $this->sortRows($rows, $request, ['sent' => ['sent', true], 'came_back' => ['came_back', true], 'rate' => ['rate', true]]);
            $this->capture(__('beauty::report.tab.nudges'), $range, $branchName, $this->nudgesTable($rows));

            return view('beauty::report.index', [...$view, 'rows' => $rows, 'totals' => $this->counted($rows, ['sent', 'no_consent', 'skipped', 'guests', 'came_back'])]);
        }

        if ($tab === 'prepaid') {
            $rows = $reports->prepaid($from, $to, $branches);
            $view['sort'] = $this->sortRows($rows, $request, ['balance' => ['balance', true], 'sold' => ['sold', true], 'breakage' => ['breakage', true]]);
            $this->capture(__('beauty::report.tab.prepaid'), $range, $branchName, $this->prepaidTable($rows));

            return view('beauty::report.index', [...$view, 'rows' => $rows, 'totals' => $this->totals($rows, ['balance', 'sold', 'used', 'breakage'])]);
        }

        $kpi = $reports->overview($from, $to, $branches);
        $this->capture(__('beauty::report.tab.overview'), $range, $branchName, $this->overviewTable($kpi));

        return view('beauty::report.index', [...$view, 'kpi' => $kpi, 'charts' => $this->charts($kpi, $reports->daily($from, $to, $branches), $range)]);
    }

    /**
     * ড্যাশবোর্ডের চার্ট — আয়ের ভাগ (ডোনাট), দিনে দিনে আয় (রেখা), হারগুলো (স্তম্ভ), নতুন/পুরনো গ্রাহক (ডোনাট)।
     *
     * @param  array<string, string|int>  $kpi
     * @param  array<string, array{service: string, product: string}>  $daily
     * @return list<Breakdown|Series>
     */
    private function charts(array $kpi, array $daily, string $range): array
    {
        $charts = [];

        if (bccomp((string) $kpi['revenue'], '0', 4) > 0) {
            $charts[] = new Breakdown(label: __('beauty::report.revenue_split'), hint: __('beauty::report.revenue_split_hint'), chart: 'donut', range: $range, parts: [
                ['label' => __('beauty::report.service'), 'value' => Money::round($kpi['service'])],
                ['label' => __('beauty::report.product'), 'value' => Money::round($kpi['product'])],
                ['label' => __('beauty::report.prepaid'), 'value' => Money::round($kpi['prepaid'])],
            ]);
        }

        $charts[] = new Series(
            label: __('beauty::report.daily'),
            points: array_map(fn (string $day, array $v): array => ['label' => CarbonImmutable::parse($day)->format('d/m'),
                'first' => Money::round($v['service']), 'second' => Money::round($v['product'])], array_keys($daily), array_values($daily)),
            firstLabel: __('beauty::report.service'), secondLabel: __('beauty::report.product'), chart: 'area', range: $range, money: true,
        );

        $charts[] = new Breakdown(label: __('beauty::report.rates'), hint: __('beauty::report.rates_hint'), chart: 'columns', range: $range, parts: [
            ['label' => __('beauty::report.utilisation'), 'value' => (string) $kpi['utilisation']],
            ['label' => __('beauty::report.rebook_rate'), 'value' => (string) $kpi['rebook_rate']],
            ['label' => __('beauty::report.retention_rate'), 'value' => (string) $kpi['retention_rate']],
            ['label' => __('beauty::report.no_show_rate'), 'value' => (string) $kpi['no_show_rate'], 'tone' => 'urgent'],
            ['label' => __('beauty::report.online_share'), 'value' => (string) $kpi['online_share']],
        ]);

        if ((int) $kpi['guests'] > 0) {
            $charts[] = new Breakdown(label: __('beauty::report.guests'), hint: __('beauty::report.guests_hint'), chart: 'donut', range: $range, parts: [
                ['label' => __('beauty::report.new_guests'), 'value' => (string) $kpi['new_guests']],
                ['label' => __('beauty::report.returning_guests'), 'value' => (string) $kpi['returning_guests']],
            ]);
        }

        return $charts;
    }

    /**
     * সারিগুলোর যোগ — সারি নিজেরাই DB-র SUM; এখানে কেবল সেগুলো জোড়া।
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function totals(array $rows, array $keys): array
    {
        $out = array_fill_keys($keys, '0.0000');
        foreach ($rows as $row) {
            foreach ($keys as $k) {
                $out[$k] = bcadd($out[$k], (string) $row[$k], 4);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, string|int>  $kpi
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function overviewTable(array $kpi): array
    {
        $m = fn ($v): string => $this->money($v);
        $p = fn ($v): string => $v.'%';

        return [[[__('beauty::report.measure'), false], [__('beauty::report.value'), true]], [
            [__('beauty::report.service'), $m($kpi['service'])],
            [__('beauty::report.product'), $m($kpi['product'])],
            [__('beauty::report.prepaid'), $m($kpi['prepaid'])],
            [__('beauty::report.revenue'), $m($kpi['revenue'])],
            [__('beauty::report.bills'), (string) $kpi['bills']],
            [__('beauty::report.average_bill'), $m($kpi['average_bill'])],
            [__('beauty::report.utilisation'), $p($kpi['utilisation'])],
            [__('beauty::report.rebook_rate'), $p($kpi['rebook_rate'])],
            [__('beauty::report.retention_rate'), $p($kpi['retention_rate'])],
            [__('beauty::report.new_guests'), (string) $kpi['new_guests']],
            [__('beauty::report.returning_guests'), (string) $kpi['returning_guests']],
            [__('beauty::report.no_show_rate'), $p($kpi['no_show_rate'])],
            [__('beauty::report.online_share'), $p($kpi['online_share'])],
        ], null];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function staffTable(array $rows): array
    {
        $t = $this->totals($rows, ['service', 'product', 'revenue']);

        return [[
            [__('beauty::report.professional'), false], [__('beauty::report.service'), true], [__('beauty::report.product'), true],
            [__('beauty::report.revenue'), true], [__('beauty::report.services_done'), true], [__('beauty::report.retail_ratio'), true],
            [__('beauty::report.utilisation'), true], [__('beauty::report.stars'), true],
        ], array_map(fn (array $r): array => [
            $r['name'], $this->money($r['service']), $this->money($r['product']), $this->money($r['revenue']), (string) $r['services'],
            $r['retail_ratio'].'%', $r['utilisation'].'%', $r['stars'] ?? '—',
        ], $rows), [__('beauty::report.total'), $this->money($t['service']), $this->money($t['product']), $this->money($t['revenue']), '', '', '', '']];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function servicesTable(array $rows): array
    {
        $t = $this->totals($rows, ['revenue', 'cost', 'profit']);

        return [[
            [__('beauty::report.service_name'), false], [__('beauty::report.services_done'), true], [__('beauty::report.revenue'), true],
            [__('beauty::report.avg_minutes'), true], [__('beauty::report.backbar_cost'), true], [__('beauty::report.profit'), true],
            [__('beauty::report.profit_each'), true],
        ], array_map(fn (array $r): array => [
            $r['name'], (string) $r['done'], $this->money($r['revenue']), (string) $r['minutes'], $this->money($r['cost']),
            $this->money($r['profit']), $this->money($r['profit_each']),
        ], $rows), [__('beauty::report.total'), (string) array_sum(array_column($rows, 'done')), $this->money($t['revenue']), '',
            $this->money($t['cost']), $this->money($t['profit']), '']];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function guestsTable(array $rows): array
    {
        $t = $this->totals($rows, ['bills', 'returns', 'prepaid', 'value']);
        $day = fn (?string $d): string => $d !== null ? CarbonImmutable::parse($d)->format('d/m/Y') : '—';

        return [[
            [__('beauty::report.customer'), false], [__('beauty::report.visits'), true], [__('beauty::report.first_visit'), false],
            [__('beauty::report.last_visit'), false], [__('beauty::report.guest_bills'), true], [__('beauty::report.guest_returns'), true],
            [__('beauty::report.guest_prepaid'), true], [__('beauty::report.guest_value'), true], [__('beauty::report.guest_average'), true],
        ], array_map(fn (array $r): array => [
            $r['customer'], (string) $r['visits'], $day($r['first']), $day($r['last']), $this->money($r['bills']), $this->money($r['returns']),
            $this->money($r['prepaid']), $this->money($r['value']), $this->money($r['average']),
        ], $rows), [__('beauty::report.total'), (string) array_sum(array_column($rows, 'visits')), '', '', $this->money($t['bills']),
            $this->money($t['returns']), $this->money($t['prepaid']), $this->money($t['value']), '']];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    private function counted(array $rows, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = array_sum(array_map('intval', array_column($rows, $k)));
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function nudgesTable(array $rows): array
    {
        $t = $this->counted($rows, ['sent', 'no_consent', 'skipped', 'guests', 'came_back']);

        return [[
            [__('beauty::report.nudge_kind'), false], [__('beauty::report.nudge_sent'), true], [__('beauty::report.nudge_no_consent'), true],
            [__('beauty::report.nudge_skipped'), true], [__('beauty::report.nudge_guests'), true], [__('beauty::report.nudge_came_back'), true],
            [__('beauty::report.nudge_rate'), true],
        ], array_map(fn (array $r): array => [
            (string) __('beauty::retention.kind.'.$r['kind']), (string) $r['sent'], (string) $r['no_consent'], (string) $r['skipped'],
            (string) $r['guests'], (string) $r['came_back'], $r['rate'].'%',
        ], $rows), [__('beauty::report.total'), (string) $t['sent'], (string) $t['no_consent'], (string) $t['skipped'], (string) $t['guests'],
            (string) $t['came_back'], \App\Modules\Beauty\Reports\BeautyReports::percent($t['came_back'], $t['guests']).'%']];
    }

    /**
     * অতিথির নাম আর পাতার চাবি — এক প্রশ্নে, কোম্পানির ভেতরে।
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function named(array $rows): array
    {
        $people = \App\Modules\Customer\Models\Customer::query()->where('company_id', CompanyContext::id())
            ->whereIn('id', array_column($rows, 'customer_id'))->get()->keyBy('id');

        return array_map(fn (array $r): array => [...$r,
            'customer' => ($p = $people->get($r['customer_id'])) !== null ? $p->name() : '—',
            'customer_key' => $p?->public_id,
        ], $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function prepaidTable(array $rows): array
    {
        $t = $this->totals($rows, ['balance', 'sold', 'used', 'breakage']);

        return [[
            [__('beauty::report.kind'), false], [__('beauty::report.holdings'), true], [__('beauty::report.balance'), true],
            [__('beauty::report.sold'), true], [__('beauty::report.used'), true], [__('beauty::report.breakage'), true],
        ], array_map(fn (array $r): array => [
            (string) __('beauty::report.kinds.'.$r['kind']), (string) $r['holdings'], $this->money($r['balance']), $this->money($r['sold']),
            $this->money($r['used']), $this->money($r['breakage']),
        ], $rows), [__('beauty::report.total'), (string) array_sum(array_column($rows, 'holdings')), $this->money($t['balance']),
            $this->money($t['sold']), $this->money($t['used']), $this->money($t['breakage'])]];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function liabilityTable(array $rows): array
    {
        $keys = ['package', 'membership', 'wallet', 'gift', 'open', 'ledger_packages', 'diff_packages', 'ledger_wallets', 'diff_wallets'];
        $t = $this->totals($rows, $keys);

        return [[[__('beauty::report.branch'), false], ...array_map(fn (string $k): array => [__('beauty::report.'.$k), true], $keys)],
            array_map(fn (array $r): array => [$r['branch'], ...array_map(fn (string $k): string => $this->money($r[$k]), $keys)], $rows),
            [__('beauty::report.total'), ...array_map(fn (string $k): string => $this->money($t[$k]), $keys)]];
    }

    /**
     * ⓘ দুই তালিকা এক টেবিলে — প্রথম ঘরে কোন ভাগের সারি
     *
     * @param  array{soon: list<array<string, mixed>>, gone: list<array<string, mixed>>}  $lists
     * @return array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}
     */
    private function expiryTable(array $lists): array
    {
        $cells = fn (string $part, array $r): array => [(string) __('beauty::report.'.$part), (string) __('beauty::report.kinds.'.$r['kind']), $r['what'],
            $r['customer'], $r['branch'], CarbonImmutable::parse($r['day'])->format('d/m/Y'), $r['units'] === null ? '' : (string) $r['units'], $this->money($r['left'])];
        $rows = [...array_map(fn (array $r): array => $cells('soon', $r), $lists['soon']), ...array_map(fn (array $r): array => $cells('gone', $r), $lists['gone'])];

        return [[
            [__('beauty::report.part'), false], [__('beauty::report.kind'), false], [__('beauty::report.what'), false], [__('beauty::report.customer'), false],
            [__('beauty::report.branch'), false], [__('beauty::report.day'), false], [__('beauty::report.units_left'), true], [__('beauty::report.left'), true],
        ], $rows, null];
    }

    /**
     * সারির সাজানো — প্রথমটা ডিফল্ট; অজানা মান নীরবে ডিফল্টে ([[BeautyLists::sort()]]-এর একই নিয়ম)। টাকার লেখা bcmath-এ তুলনা,
     * নাম লেখায়, খালি (null) সবশেষে। ⓘ রপ্তানির আগে — ফাইল আর পর্দার সারির ক্রম এক।
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{0: string, 1: bool}>  $sorts  চাবি => [ঘর, বড় আগে?]
     */
    private function sortRows(array &$rows, Request $request, array $sorts): string
    {
        $chosen = (string) $request->query('sort', '');
        if (! array_key_exists($chosen, $sorts)) {
            $chosen = (string) array_key_first($sorts);
        }
        [$field, $desc] = $sorts[$chosen];
        usort($rows, function (array $a, array $b) use ($field, $desc): int {
            $x = $a[$field] ?? null;
            $y = $b[$field] ?? null;
            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null);
            }
            $order = is_numeric($x) && is_numeric($y) ? bccomp((string) $x, (string) $y, 4) : strcmp((string) $x, (string) $y);

            return $desc ? -$order : $order;
        });

        return $chosen;
    }

    /** ⓘ ফাইলে খালি সংখ্যা (Excel-এর SUM চলে), কাগজে আর পর্দায় কমাসহ */
    private function money(mixed $value): string
    {
        return app(ListExport::class)->isPaper() || ! app(ListExport::class)->wanted() ? Money::format($value) : Money::round($value);
    }

    /**
     * খোলা ভাগের টেবিল কেন্দ্রীয় রপ্তানিতে — `?export=` না থাকলে কিছু করে না ([[\App\Core\Support\ReportPaper::capture()]]-এর মতো,
     * তবে কাগজ ছাড়া ফাইলেও)।
     *
     * @param  array{0: list<array{0: string, 1: bool}>, 1: list<list<string>>, 2: list<string>|null}  $table
     */
    private function capture(string $title, string $period, string $branch, array $table): void
    {
        $export = app(ListExport::class);
        if (! $export->wanted()) {
            return;
        }

        [$columns, $rows, $footer] = $table;
        $keys = array_map(fn (int $i): string => 'c'.$i, array_keys($columns));

        $export->describe(['title' => $title, 'title_en' => '', 'period' => $period, 'facts' => [__('beauty::report.branch').': '.$branch]]);
        $export->numeric(array_values(array_filter($keys, fn (string $key, int $i): bool => $columns[$i][1], ARRAY_FILTER_USE_BOTH)));
        $export->capture(
            array_map(fn (string $key, int $i): array => ['key' => $key, 'label' => (string) $columns[$i][0], 'render' => null], $keys, array_keys($keys)),
            array_map(fn (array $cells): array => ['__cells' => array_values($cells)], $rows),
            fn (array $row, array $column): string => (string) ($row['__cells'][(int) substr($column['key'], 1)] ?? ''),
        );
        if ($footer !== null) {
            $export->footer($footer);
        }
    }
}
