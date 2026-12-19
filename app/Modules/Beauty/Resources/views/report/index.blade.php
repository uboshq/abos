{{-- ⭐ বিউটি B5 — রিপোর্টের এক পাতা, কয়েক ভাগ ([[\App\Modules\Beauty\Http\Controllers\ReportController]]); অঙ্ক সব [[\App\Modules\Beauty\Reports\BeautyReports]]-এর DB SUM।
     ⓘ ABOS-এর তালিকার ছাঁচ: ছাঁকনির প্যানেল (রিপোর্ট মোড — শাখা, তারিখ), টুলবার (কলাম, Excel/PDF/ছাপা, সাজানো), সারির ⋮ মেনু।
     ⓘ Excel আর ছাপা: খোলা ভাগের টেবিলটাই (`?export=xlsx|pdf|print`), পর্দার একই সংখ্যা ও একই ক্রম। --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $keep = array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch' => $branch, 'sort' => request('sort')], fn ($v) => $v !== null && $v !== '');
    $sorts = [];
    $columns = [];
    if ($tab === 'staff') {
        $sorts = ['revenue' => __('beauty::report.revenue'), 'name' => __('beauty::lists.sort.name'), 'services' => __('beauty::report.services_done'), 'utilisation' => __('beauty::report.utilisation')];
        $columns = [
            ['key' => 'name', 'label' => __('beauty::report.professional'), 'width' => '12rem'],
            ['key' => 'service', 'label' => __('beauty::report.service'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['service'])],
            ['key' => 'product', 'label' => __('beauty::report.product'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['product'])],
            ['key' => 'revenue', 'label' => __('beauty::report.revenue'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['revenue'])],
            ['key' => 'services', 'label' => __('beauty::report.services_done'), 'numeric' => true, 'width' => '6rem'],
            ['key' => 'retail_ratio', 'label' => __('beauty::report.retail_ratio'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => $r['retail_ratio'].'%'],
            ['key' => 'utilisation', 'label' => __('beauty::report.utilisation'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => $r['utilisation'].'%'],
            ['key' => 'stars', 'label' => __('beauty::report.stars'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => ($r['stars'] ?? '—').($r['reviews'] > 0 ? ' ('.$r['reviews'].')' : '')],
        ];
    } elseif ($tab === 'services') {
        $sorts = ['revenue' => __('beauty::report.revenue'), 'name' => __('beauty::lists.sort.name'), 'done' => __('beauty::report.services_done'), 'profit' => __('beauty::report.profit')];
        $columns = [
            ['key' => 'name', 'label' => __('beauty::report.service_name'), 'width' => '14rem'],
            ['key' => 'done', 'label' => __('beauty::report.services_done'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem'],
            ['key' => 'revenue', 'label' => __('beauty::report.revenue'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['revenue'])],
            ['key' => 'minutes', 'label' => __('beauty::report.avg_minutes'), 'numeric' => true, 'width' => '6rem'],
            ['key' => 'cost', 'label' => __('beauty::report.backbar_cost'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['cost'])],
            ['key' => 'profit', 'label' => __('beauty::report.profit'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['profit'])],
            ['key' => 'profit_each', 'label' => __('beauty::report.profit_each'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['profit_each'])],
        ];
    } elseif ($tab === 'prepaid') {
        $sorts = ['balance' => __('beauty::report.balance'), 'sold' => __('beauty::report.sold'), 'breakage' => __('beauty::report.breakage')];
        $columns = [
            ['key' => 'kind', 'label' => __('beauty::report.kind'), 'width' => '10rem', 'render' => fn ($r) => __('beauty::report.kinds.'.$r['kind'])],
            ['key' => 'holdings', 'label' => __('beauty::report.holdings'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem'],
            ['key' => 'balance', 'label' => __('beauty::report.balance'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['balance'])],
            ['key' => 'sold', 'label' => __('beauty::report.sold'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['sold'])],
            ['key' => 'used', 'label' => __('beauty::report.used'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['used'])],
            ['key' => 'breakage', 'label' => __('beauty::report.breakage'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['breakage'])],
        ];
    }
    $count = fn (string $k) => (string) array_sum(array_map('intval', array_column($rows ?? [], $k)));
    $grand = match ($tab) {
        'staff' => $totals ?? [],
        'services' => ($totals ?? []) + ['done' => $count('done')],
        'prepaid' => ($totals ?? []) + ['holdings' => $count('holdings')],
        default => [],
    };
    $menuFor = fn ($r) => match ($tab) {
        'staff' => \App\Modules\Beauty\Support\BeautyRowMenu::reportStaff($r, $to->format('Y-m')),
        'services' => \App\Modules\Beauty\Support\BeautyRowMenu::reportService($r),
        default => \App\Modules\Beauty\Support\BeautyRowMenu::reportPrepaid($r),
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::report.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::report.title')" :subtitle="__('beauty::report.subtitle')" />
    <x-ui.errors />

    <nav class="print-hide mb-3 flex flex-wrap gap-2" aria-label="{{ __('beauty::report.title') }}">
        @foreach (\App\Modules\Beauty\Http\Controllers\ReportController::TABS as $t)
            @continue (in_array($t, \App\Modules\Beauty\Http\Controllers\ReportController::PREPAID_TABS, true) && ! auth()->user()?->can(\App\Modules\Beauty\Http\Controllers\ReportController::PREPAID_KEY))
            <x-ui.button :href="route('beauty.report.index', [...\Illuminate\Support\Arr::except($keep, 'sort'), 'tab' => $t])" :tone="$t === $tab ? 'primary' : 'secondary'">{{ __('beauty::report.tab.'.$t) }}</x-ui.button>
        @endforeach
    </nav>

    <p class="mb-3 text-sm text-(--color-ink-muted)" data-report-range>{{ in_array($tab, \App\Modules\Beauty\Http\Controllers\ReportController::AS_ON_TABS, true) ? __('beauty::report.as_on', ['day' => $to->format('d/m/Y')]) : $range }} · {{ $branch !== null ? ($branches[$branch] ?? '') : __('beauty::report.all_branches') }}</p>

    @if ($tab === 'overview')
        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
        <div data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents" data-report-filter>
                <input type="hidden" name="tab" value="{{ $tab }}">
                <x-ui.toolbar :title="__('beauty::report.tab.overview')" :search="false" :facets="$filters" :density="false" />
            </form>
        </div>
        <section data-boxed data-report-kpis class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['revenue', $money($kpi['revenue']), null], ['service', $money($kpi['service']), null], ['product', $money($kpi['product']), null],
                ['prepaid', $money($kpi['prepaid']), null], ['average_bill', $money($kpi['average_bill']), null],
                ['utilisation', $kpi['utilisation'].'%', 'utilisation_hint'], ['rebook_rate', $kpi['rebook_rate'].'%', 'rebook_hint'],
                ['retention_rate', $kpi['retention_rate'].'%', 'retention_hint'], ['new_guests', (string) $kpi['new_guests'], null],
                ['returning_guests', (string) $kpi['returning_guests'], null], ['no_show_rate', $kpi['no_show_rate'].'%', null],
                ['online_share', $kpi['online_share'].'%', null],
            ] as [$key, $shown, $hint])
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-kpi="{{ $key }}">
                    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::report.'.$key) }}</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $shown }}</p>
                    @if ($hint) <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::report.'.$hint) }}</p> @endif
                </div>
            @endforeach
        </section>

        <section class="grid gap-4 md:grid-cols-2" data-report-charts>
            @foreach ($charts as $chart)
                <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <x-dashboard.chart :panel="$chart" />
                </div>
            @endforeach
        </section>
        </x-ui.filter-layout>
    @elseif ($tab === 'liability')
        @include('beauty::report._liability')
    @elseif ($tab === 'expiry')
        @include('beauty::report._expiry')
    @elseif ($tab === 'guests')
        @include('beauty::report._guests')
    @elseif ($tab === 'nudges')
        @include('beauty::report._nudges')
    @else
        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
<div data-boxed data-report-table="{{ $tab }}" class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
    <form id="list-form" method="GET" class="contents" data-report-filter>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.toolbar :title="__('beauty::report.tab.'.$tab)" :count="(string) count($rows)" :columns="$columns" :search="false" :sort="$sorts" :facets="$filters" :density="false" />
    </form>
        @if ($tab === 'prepaid') <p class="px-4 pt-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.prepaid_hint') }}</p> @endif
    <x-ui.table :empty="__('beauty::report.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand"
                :row-attributes="fn ($r) => ['data-report-row' => $r['id'] ?? $r['kind']]"
                :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => $menuFor($r)])" />
        <div @if ($tab === 'prepaid') data-report-liability data-report-breakage @endif>
            <x-ui.list-totals :rows="count($rows)" :totals="collect($totals)->map(fn ($v, $k) => ['label' => __('beauty::report.'.$k), 'value' => $money($v)])->values()->all()" />
        </div>
</div>
</x-ui.filter-layout>
    @endif
</x-layouts.app>
