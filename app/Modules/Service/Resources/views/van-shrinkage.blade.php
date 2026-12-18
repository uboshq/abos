{{-- ⭐ সার্ভিসের ফাঁক ২০৯ — ভ্যানের ঘাটতি ([[VanShrinkageController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.shrink_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.shrink_title')" :subtitle="__('service::field.shrink_hint')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-van-shrinkage class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.technician') }}</th>
                    <th class="text-end">{{ __('service::field.shrink_counts') }}</th>
                    <th class="text-end">{{ __('service::field.shrink_short') }}</th>
                    <th class="text-end">{{ __('service::field.shrink_over') }}</th>
                    <th class="text-end">{{ __('service::field.shrink_net') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr class="border-t border-(--color-border)" data-shrink-row="{{ $r['tech']->id }}">
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('service.technician.van', ['technician' => $r['tech']->id]) }}">{{ $r['tech']->name() }}</a></td>
                            <td class="text-end tabular-nums">{{ $r['counts'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['short']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['over']) }}</td>
                            <td class="text-end"><x-ui.badge :tone="bccomp($r['net'], '0', 4) < 0 ? 'danger' : 'success'">{{ \App\Core\Support\Money::format($r['net']) }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.total') }}</td>
                    <td class="text-end tabular-nums">{{ $rows->sum('counts') }}</td>
                    <td class="text-end tabular-nums" data-shrink-total>{{ \App\Core\Support\Money::format((string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['short'], 4), '0')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['over'], 4), '0')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['net'], 4), '0')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
