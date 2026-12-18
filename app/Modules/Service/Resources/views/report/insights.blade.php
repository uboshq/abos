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
                    <td colspan="2">{{ __('service::field.insight_total') }}</td>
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
</x-layouts.app>
