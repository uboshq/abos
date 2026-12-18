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
</x-layouts.app>
