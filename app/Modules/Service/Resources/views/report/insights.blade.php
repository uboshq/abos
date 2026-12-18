{{-- ⭐ সার্ভিসের পঞ্চম ফাঁকের তালিকা (১৭১–১৮৫) — আরও রিপোর্ট ([[ServiceInsightsController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.insights_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.insights_title')" :subtitle="$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    {{-- ⭐ ফাঁক ১৭৩ — বাইরের মেরামতকারী ধরে --}}
    <section data-boxed data-insight-sublets class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_sublets') }}</h2>
        @if ($sublets->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.sublet_vendor') }}</th>
                    <th class="text-end">{{ __('service::field.insight_sent') }}</th>
                    <th class="text-end">{{ __('service::field.insight_cost') }}</th>
                    <th class="text-end">{{ __('service::field.insight_avg_days') }}</th>
                    <th class="text-end">{{ __('service::field.insight_late') }}</th>
                    <th class="text-end">{{ __('service::field.insight_out') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($sublets as $r)
                        <tr class="border-t border-(--color-border)" data-sublet-vendor="{{ $r['vendor'] }}">
                            <td>{{ $r['vendor'] }}</td>
                            <td class="text-end tabular-nums" data-sent>{{ $r['sent'] }}</td>
                            <td class="text-end tabular-nums" data-cost>{{ \App\Core\Support\Money::format($r['cost']) }}</td>
                            <td class="text-end tabular-nums">{{ $r['avg_days'] ?? '—' }}</td>
                            <td class="text-end tabular-nums" data-late>{{ $r['late'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['out'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td class="text-end tabular-nums">{{ $sublets->sum('sent') }}</td>
                    <td class="text-end tabular-nums" data-cost-total>{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($sublets, 'cost')) }}</td>
                    <td></td>
                    <td class="text-end tabular-nums">{{ $sublets->sum('late') }}</td>
                    <td class="text-end tabular-nums">{{ $sublets->sum('out') }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৭৪ — বারবার আসা গ্রাহক --}}
    <section data-boxed data-insight-customers class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_customers') }}</h2>
        <div class="mb-3 grid gap-4 sm:grid-cols-3">
            <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_customer_count') }}</div><div class="text-lg font-semibold tabular-nums" data-customer-count>{{ $customers['customers'] }}</div></div>
            <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_returning') }}</div><div class="text-lg font-semibold tabular-nums" data-returning>{{ $customers['returning'] }}</div></div>
            <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_returning_pct') }}</div><div class="text-lg font-semibold tabular-nums">{{ $customers['returning_pct'] === null ? '—' : $customers['returning_pct'].'%' }}</div></div>
        </div>
        @if ($customers['top']->isNotEmpty())
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.customer') }}</th>
                    <th class="text-start">{{ __('service::field.customer_phone') }}</th>
                    <th class="text-end">{{ __('service::field.insight_jobs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_billed') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($customers['top'] as $r)
                        <tr class="border-t border-(--color-border)" data-top-customer>
                            <td>{{ $r['name'] }}</td><td>{{ $r['phone'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['jobs'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['billed']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="2">{{ __('service::field.insight_top_total') }}</td>
                    <td class="text-end tabular-nums">{{ $customers['top']->sum('jobs') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($customers['top'], 'billed')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৭৫ — লোনারের ব্যবহার --}}
    <section data-boxed data-insight-loaners class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_loaners') }}</h2>
        @if ($loaners->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.insight_loaner') }}</th>
                    <th class="text-end">{{ __('service::field.insight_issues') }}</th>
                    <th class="text-end">{{ __('service::field.insight_days_out') }}</th>
                    <th class="text-end">{{ __('service::field.insight_use_pct') }}</th>
                    <th class="text-end">{{ __('service::field.insight_damaged') }}</th>
                    <th class="text-end">{{ __('service::field.insight_out_now') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($loaners as $r)
                        <tr class="border-t border-(--color-border)" data-loaner-row="{{ $r['name'] }}">
                            <td>{{ $r['name'] }} <span class="text-(--color-ink-muted)">{{ $r['imei'] }}</span></td>
                            <td class="text-end tabular-nums" data-issues>{{ $r['issues'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['days_out'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['use_pct'] }}%</td>
                            <td class="text-end tabular-nums">{{ $r['damaged'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['out_days'] === null ? '—' : __('service::field.insight_days', ['n' => $r['out_days']]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td class="text-end tabular-nums">{{ $loaners->sum('issues') }}</td>
                    <td class="text-end tabular-nums">{{ round($loaners->sum('days_out'), 1) }}</td>
                    <td></td>
                    <td class="text-end tabular-nums">{{ $loaners->sum('damaged') }}</td>
                    <td class="text-end tabular-nums">{{ $loaners->whereNotNull('out_days')->count() }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৭৬ — বুকিং থেকে কাজ --}}
    <section data-boxed data-insight-bookings class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_bookings') }}</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)">
                <th class="text-start">{{ __('service::field.insight_channel') }}</th>
                <th class="text-end">{{ __('service::field.insight_booked') }}</th>
                <th class="text-end">{{ __('service::field.insight_became_job') }}</th>
                <th class="text-end">{{ __('service::field.insight_declined') }}</th>
                <th class="text-end">{{ __('service::field.insight_cancelled') }}</th>
                <th class="text-end">{{ __('service::field.insight_waiting') }}</th>
                <th class="text-end">{{ __('service::field.insight_rate') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($bookings['rows'] as $r)
                    <tr @class(['border-t border-(--color-border)', 'font-semibold' => $r['channel'] === 'all']) data-booking-channel="{{ $r['channel'] }}">
                        <td>{{ __('service::field.insight_channel_is.'.$r['channel']) }}</td>
                        <td class="text-end tabular-nums" data-total>{{ $r['total'] }}</td>
                        <td class="text-end tabular-nums" data-jobs>{{ $r['jobs'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['declined'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['cancelled'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['waiting'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['rate'] === null ? '—' : $r['rate'].'%' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($bookings['reasons']->isNotEmpty())
            <h3 class="mt-3 text-sm font-medium">{{ __('service::field.insight_decline_reasons') }}</h3>
            <ul class="mt-1 text-sm">
                @foreach ($bookings['reasons'] as $r)
                    <li>{{ $r['reason'] }} — <span class="tabular-nums">{{ $r['count'] }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৭৭ — এস্টিমেট থেকে কাজ --}}
    <section data-boxed data-insight-estimates class="mt-4 grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3 lg:grid-cols-6">
        <h2 class="font-semibold sm:col-span-3 lg:col-span-6">{{ __('service::field.insight_estimates') }}</h2>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_estimate_count') }}</div><div class="text-lg font-semibold tabular-nums" data-estimate-count>{{ $estimates['count'] }}</div><div class="text-xs tabular-nums">{{ \App\Core\Support\Money::format($estimates['value']) }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_became_job') }}</div><div class="text-lg font-semibold tabular-nums" data-estimate-converted>{{ $estimates['converted'] }}</div><div class="text-xs tabular-nums">{{ \App\Core\Support\Money::format($estimates['converted_value']) }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_rate') }}</div><div class="text-lg font-semibold tabular-nums">{{ $estimates['rate'] === null ? '—' : $estimates['rate'].'%' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_value_rate') }}</div><div class="text-lg font-semibold tabular-nums">{{ $estimates['value_rate'] === null ? '—' : $estimates['value_rate'].'%' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_expired') }}</div><div class="text-lg font-semibold tabular-nums" data-estimate-expired>{{ $estimates['expired'] }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.insight_still_valid') }}</div><div class="text-lg font-semibold tabular-nums">{{ $estimates['open'] }}</div></div>
    </section>

    {{-- ⭐ ফাঁক ১৭৮ — ব্র্যান্ড ধরে লাভ --}}
    <section data-boxed data-insight-brands class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_brands') }}</h2>
        @if ($brands->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.brand') }}</th>
                    <th class="text-end">{{ __('service::field.insight_jobs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_revenue') }}</th>
                    <th class="text-end">{{ __('service::field.insight_costs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_profit') }}</th>
                    <th class="text-end">{{ __('service::field.insight_margin') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($brands as $r)
                        <tr class="border-t border-(--color-border)" data-brand-row="{{ $r['name'] }}">
                            <td>{{ $r['name'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['jobs'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['revenue']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(bcsub($r['revenue'], $r['profit'], 4)) }}</td>
                            <td class="text-end tabular-nums" data-profit>{{ \App\Core\Support\Money::format($r['profit']) }}</td>
                            <td class="text-end tabular-nums">{{ $r['margin'] === null ? '—' : $r['margin'].'%' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td class="text-end tabular-nums">{{ $brands->sum('jobs') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($brands, 'revenue')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(bcsub(\App\Modules\Service\Services\ServiceInsights::sum($brands, 'revenue'), \App\Modules\Service\Services\ServiceInsights::sum($brands, 'profit'), 4)) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($brands, 'profit')) }}</td>
                    <td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৭৯ — কখন কাজ জমা পড়ে: দিন × দুই ঘণ্টা; ঘন রং = বেশি --}}
    <section data-boxed data-insight-heat class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_heat') }} <span class="text-sm font-normal text-(--color-ink-muted)">· {{ $heat['total'] }}</span></h2>
        <table class="w-full text-xs">
            <thead><tr class="text-(--color-ink-muted)">
                <th class="text-start"></th>
                @foreach ($heat['bands'] as $h)<th class="text-center tabular-nums">{{ sprintf('%02d', $h) }}</th>@endforeach
                <th class="text-end">{{ __('service::field.insight_total') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($heat['days'] as $d)
                    <tr data-heat-day="{{ $d }}">
                        <td><span class="pe-2">{{ \Illuminate\Support\Carbon::now()->startOfWeek(\Illuminate\Support\Carbon::SATURDAY)->addDays(($d + 1) % 7)->translatedFormat('l') }}</span></td>
                        @foreach ($heat['bands'] as $h)
                            @php($n = $heat['cells'][$d][$h])
                            <td @class(['text-center tabular-nums rounded', 'bg-(--color-surface-muted)' => $n === 0,
                                'bg-(--color-badge-info-bg)' => $n > 0 && $n * 3 <= $heat['max'] * 2, 'bg-(--color-badge-pending-bg) font-semibold' => $n > 0 && $n * 3 > $heat['max'] * 2])
                                data-heat-cell="{{ $d }}-{{ $h }}">{{ $n ?: '' }}</td>
                        @endforeach
                        <td class="text-end tabular-nums">{{ array_sum($heat['cells'][$d]) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    {{-- ⭐ ফাঁক ১৮০ — চুক্তির লাভ (লোকসান আগে) --}}
    <section data-boxed data-insight-contracts class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_contracts') }}</h2>
        @if ($contracts->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.contract_no') }}</th>
                    <th class="text-start">{{ __('service::field.customer') }}</th>
                    <th class="text-end">{{ __('service::field.insight_contract_price') }}</th>
                    <th class="text-end">{{ __('service::field.insight_jobs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_costs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_profit') }}</th>
                    <th class="text-end">{{ __('service::field.insight_time_pct') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($contracts as $r)
                        <tr class="border-t border-(--color-border)" data-contract-row="{{ $r['no'] }}">
                            <td>{{ $r['no'] }}</td>
                            <td>{{ $r['customer'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['price']) }}</td>
                            <td class="text-end tabular-nums">{{ $r['jobs'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['cost']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['profit']) }}</td>
                            <td class="text-end tabular-nums">{{ $r['time_pct'].'%' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td></td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($contracts, 'price')) }}</td>
                    <td class="text-end tabular-nums">{{ $contracts->sum('jobs') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($contracts, 'cost')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($contracts, 'profit')) }}</td>
                    <td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৮১ — প্যাকেজের অব্যবহৃত দায় (আজ) --}}
    <section data-boxed data-insight-liability class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_liability') }}</h2>
        @if ($liability->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.insight_package') }}</th>
                    <th class="text-end">{{ __('service::field.insight_active_sales') }}</th>
                    <th class="text-end">{{ __('service::field.insight_sold') }}</th>
                    <th class="text-end">{{ __('service::field.insight_used') }}</th>
                    <th class="text-end">{{ __('service::field.insight_owed') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($liability as $r)
                        <tr class="border-t border-(--color-border)" data-liability-row="{{ $r['package'] }}">
                            <td>{{ $r['package'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['sales'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['sold']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['used']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['owed']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td class="text-end tabular-nums">{{ $liability->sum('sales') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($liability, 'sold')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($liability, 'used')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($liability, 'owed')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৮২ — ব্র্যান্ড ধরে ওয়ারেন্টির খরচ --}}
    <section data-boxed data-insight-warranty class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_warranty') }}</h2>
        @if ($warranty->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.brand') }}</th>
                    <th class="text-end">{{ __('service::field.insight_jobs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_costs') }}</th>
                    <th class="text-end">{{ __('service::field.insight_claimed') }}</th>
                    <th class="text-end">{{ __('service::field.insight_received') }}</th>
                    <th class="text-end">{{ __('service::field.insight_net_cost') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($warranty as $r)
                        <tr class="border-t border-(--color-border)" data-warranty-row="{{ $r['brand'] }}">
                            <td>{{ $r['brand'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['jobs'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['cost']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['claimed']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['received']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td class="text-end tabular-nums">{{ $warranty->sum('jobs') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($warranty, 'cost')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($warranty, 'claimed')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($warranty, 'received')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(\App\Modules\Service\Services\ServiceInsights::sum($warranty, 'net')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৮৩ — টেকনিশিয়ানের দক্ষতার ছক --}}
    <section data-boxed data-insight-skills class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_skills') }}</h2>
        @if ($skills['rows']->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-xs">
                <thead><tr class="text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.insight_technician') }}</th>
                    @foreach ($skills['skills'] as $skill)<th class="text-center">{{ __('service::field.skill_is.'.$skill) }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($skills['rows'] as $r)
                        <tr class="border-t border-(--color-border)" data-skill-row="{{ $r['name'] }}">
                            <td>{{ $r['name'] }}</td>
                            @foreach ($skills['skills'] as $skill)
                                <td class="text-center" data-skill-cell="{{ $skill }}" data-state="{{ $r['cells'][$skill] }}">
                                    @if ($r['cells'][$skill] !== 'none')
                                        <x-ui.badge :tone="['ok' => 'success', 'soon' => 'pending', 'expired' => 'danger'][$r['cells'][$skill]]">{{ __('service::field.insight_skill_is.'.$r['cells'][$skill]) }}</x-ui.badge>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_skill_have') }}</td>
                    @foreach ($skills['skills'] as $skill)<td class="text-center tabular-nums">{{ $skills['have'][$skill] }}</td>@endforeach
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৮৫ — কোথায় কাজ হারাই --}}
    <section data-boxed data-insight-lost class="mt-4 grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:grid-cols-2">
        <h2 class="font-semibold lg:col-span-2">{{ __('service::field.insight_lost') }} <span class="text-sm font-normal text-(--color-ink-muted)">· {{ $lost['total'] }}</span></h2>
        @if ($lost['total'] === 0)
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.insight_lost_to') }}</th><th class="text-start">{{ __('service::field.insight_lost_from') }}</th><th class="text-end">{{ __('service::field.insight_jobs') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($lost['stages'] as $r)
                        <tr class="border-t border-(--color-border)" data-lost-stage="{{ $r['to'] }}-{{ $r['from'] }}">
                            <td>{{ __('service::field.state_is.'.$r['to']) }}</td><td>{{ __('service::field.state_is.'.$r['from']) }}</td><td class="text-end tabular-nums">{{ $r['count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold"><td colspan="2">{{ __('service::field.insight_total') }}</td><td class="text-end tabular-nums">{{ $lost['total'] }}</td></tr></tfoot>
            </table>
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.insight_lost_to') }}</th><th class="text-start">{{ __('service::field.insight_reason') }}</th><th class="text-end">{{ __('service::field.insight_jobs') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($lost['reasons'] as $r)
                        <tr class="border-t border-(--color-border)" data-lost-reason>
                            <td>{{ __('service::field.state_is.'.$r['to']) }}</td><td>{{ $r['reason'] }}</td><td class="text-end tabular-nums">{{ $r['count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ১৮৮ — কাজের ঘড়ি কেন থামে --}}
    <section data-boxed data-insight-stops class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.insight_stops') }}</h2>
        @if ($stops->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.stop_reason') }}</th>
                    <th class="text-end">{{ __('service::field.insight_stops_count') }}</th>
                    <th class="text-end">{{ __('service::field.insight_minutes_before') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($stops as $r)
                        <tr class="border-t border-(--color-border)" data-stop-reason="{{ $r['reason'] ?? 'none' }}">
                            <td>{{ $r['reason'] === null ? '—' : __('service::field.stop_reason_is.'.$r['reason']) }}</td>
                            <td class="text-end tabular-nums">{{ $r['count'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['minutes'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.insight_total') }}</td>
                    <td class="text-end tabular-nums">{{ $stops->sum('count') }}</td>
                    <td class="text-end tabular-nums">{{ $stops->sum('minutes') }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
