{{-- ⭐ বিউটি B5 — রিপোর্টের এক পাতা, চার ভাগ ([[\App\Modules\Beauty\Http\Controllers\ReportController]]); অঙ্ক সব [[\App\Modules\Beauty\Reports\BeautyReports]]-এর DB SUM।
     ⓘ Excel আর ছাপা: খোলা ভাগের টেবিলটাই (`?export=xlsx|print`), পর্দার একই সংখ্যা। --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $keep = array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch' => $branch], fn ($v) => $v !== null);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::report.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::report.title')" :subtitle="__('beauty::report.subtitle')" />
    <x-ui.errors />

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" action="{{ route('beauty.report.index') }}" class="flex flex-wrap items-end gap-2" data-report-filter>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <x-ui.field id="report-from" name="from" type="date" :label="__('beauty::report.from')" :value="$from->toDateString()" />
            <x-ui.field id="report-to" name="to" type="date" :label="__('beauty::report.to')" :value="$to->toDateString()" />
            <x-ui.select id="report-branch" name="branch" :label="__('beauty::report.branch')" :options="$branches" :selected="$branch" :placeholder="__('beauty::report.all_branches')" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::report.show') }}</x-ui.button>
        </form>
        @if (\App\Core\Services\ListExport::mayExport(auth()->user()))
            <x-ui.button tone="secondary" icon="download" data-report-excel
                :href="route('beauty.report.index', [...$keep, 'tab' => $tab, 'export' => 'xlsx'])">{{ __('beauty::report.excel') }}</x-ui.button>
        @endif
        <x-ui.print-view-button />
    </div>

    <nav class="print-hide mb-3 flex flex-wrap gap-2" aria-label="{{ __('beauty::report.title') }}">
        @foreach (\App\Modules\Beauty\Http\Controllers\ReportController::TABS as $t)
            @continue (in_array($t, \App\Modules\Beauty\Http\Controllers\ReportController::PREPAID_TABS, true) && ! auth()->user()?->can(\App\Modules\Beauty\Http\Controllers\ReportController::PREPAID_KEY))
            <x-ui.button :href="route('beauty.report.index', [...$keep, 'tab' => $t])" :tone="$t === $tab ? 'primary' : 'secondary'">{{ __('beauty::report.tab.'.$t) }}</x-ui.button>
        @endforeach
    </nav>

    <p class="mb-3 text-sm text-(--color-ink-muted)" data-report-range>{{ in_array($tab, \App\Modules\Beauty\Http\Controllers\ReportController::AS_ON_TABS, true) ? __('beauty::report.as_on', ['day' => $to->format('d/m/Y')]) : $range }} · {{ $branch !== null ? ($branches[$branch] ?? '') : __('beauty::report.all_branches') }}</p>

    @if ($tab === 'overview')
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
    @elseif ($tab === 'liability')
        @include('beauty::report._liability')
    @elseif ($tab === 'expiry')
        @include('beauty::report._expiry')
    @elseif ($tab === 'guests')
        @include('beauty::report._guests')
    @elseif ($tab === 'nudges')
        @include('beauty::report._nudges')
    @else
        <section data-boxed data-report-table="{{ $tab }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            @if ($tab === 'prepaid') <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.prepaid_hint') }}</p> @endif
            @if ($rows === [])
                <x-ui.empty-state :message="__('beauty::report.none')" />
            @else
                <table class="ui-list w-full">
                    @if ($tab === 'staff')
                        <thead><tr>
                            <th scope="col" class="text-left">{{ __('beauty::report.professional') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.service') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.product') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.revenue') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.services_done') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.retail_ratio') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.utilisation') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.stars') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr data-report-row="{{ $r['id'] }}">
                                    <td>{{ $r['name'] }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['service']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['product']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['revenue']) }}</td>
                                    <td class="text-right tabular-nums">{{ $r['services'] }}</td>
                                    <td class="text-right tabular-nums">{{ $r['retail_ratio'] }}%</td>
                                    <td class="text-right tabular-nums">{{ $r['utilisation'] }}%</td>
                                    <td class="text-right tabular-nums">{{ $r['stars'] ?? '—' }}@if ($r['reviews'] > 0) <span class="text-xs text-(--color-ink-muted)">({{ $r['reviews'] }})</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="font-semibold">
                            <td>{{ __('beauty::report.total') }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['service']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['product']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['revenue']) }}</td>
                            <td colspan="4"></td>
                        </tr></tfoot>
                    @elseif ($tab === 'services')
                        <thead><tr>
                            <th scope="col" class="text-left">{{ __('beauty::report.service_name') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.services_done') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.revenue') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.avg_minutes') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.backbar_cost') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.profit') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.profit_each') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr data-report-row="{{ $r['id'] }}">
                                    <td>{{ $r['name'] }}</td>
                                    <td class="text-right tabular-nums">{{ $r['done'] }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['revenue']) }}</td>
                                    <td class="text-right tabular-nums">{{ $r['minutes'] }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['cost']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['profit']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['profit_each']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="font-semibold">
                            <td>{{ __('beauty::report.total') }}</td>
                            <td class="text-right tabular-nums">{{ array_sum(array_column($rows, 'done')) }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['revenue']) }}</td>
                            <td></td>
                            <td class="text-right tabular-nums">{{ $money($totals['cost']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['profit']) }}</td>
                            <td></td>
                        </tr></tfoot>
                    @else
                        <thead><tr>
                            <th scope="col" class="text-left">{{ __('beauty::report.kind') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.holdings') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.balance') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.sold') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.used') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::report.breakage') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr data-report-row="{{ $r['kind'] }}">
                                    <td>{{ __('beauty::report.kinds.'.$r['kind']) }}</td>
                                    <td class="text-right tabular-nums">{{ $r['holdings'] }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['balance']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['sold']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['used']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($r['breakage']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="font-semibold">
                            <td>{{ __('beauty::report.total') }}</td>
                            <td class="text-right tabular-nums">{{ array_sum(array_column($rows, 'holdings')) }}</td>
                            <td class="text-right tabular-nums" data-report-liability>{{ $money($totals['balance']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['sold']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($totals['used']) }}</td>
                            <td class="text-right tabular-nums" data-report-breakage>{{ $money($totals['breakage']) }}</td>
                        </tr></tfoot>
                    @endif
                </table>
                <x-ui.list-totals :rows="count($rows)" :totals="collect($totals)->map(fn ($v, $k) => ['label' => __('beauty::report.'.$k), 'value' => $money($v)])->values()->all()" />
            @endif
        </section>
    @endif
</x-layouts.app>
