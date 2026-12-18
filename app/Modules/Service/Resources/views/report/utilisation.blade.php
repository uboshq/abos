{{-- ⭐ সার্ভিসের ফাঁক ২৩০ — টেকনিশিয়ানের ব্যবহার, ১২ সপ্তাহ ([[KpiExtras::utilisation()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::kpix.util_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::kpix.util_title')" :subtitle="__('service::kpix.util_hint', ['h' => intdiv($util['capacity_minutes'], 60)])" />

    <section data-boxed data-utilisation class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($util['rows'] === [])
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::kpix.util_none') }}</p>
        @else
            <table class="ui-list w-full text-sm">
                <thead><tr>
                    <th class="text-start">{{ __('service::kpix.util_tech') }}</th>
                    @foreach ($util['weeks'] as $w)
                        <th class="text-end">{{ \Illuminate\Support\Carbon::parse($w)->format('d/m') }}</th>
                    @endforeach
                    <th class="text-end">{{ __('service::kpix.util_hours') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($util['rows'] as $r)
                        <tr data-util-row>
                            <td>{{ $r['technician'] }}</td>
                            @foreach ($util['weeks'] as $w)
                                <td class="text-end tabular-nums" data-util-week="{{ $w }}">{{ $r['weeks'][$w] === null ? '—' : $r['weeks'][$w].'%' }}</td>
                            @endforeach
                            <td class="text-end tabular-nums">{{ round($r['minutes'] / 60, 1) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="font-semibold">
                    <td>{{ __('service::kpix.util_total') }}</td>
                    @foreach ($util['weeks'] as $w)
                        <td></td>
                    @endforeach
                    <td class="text-end tabular-nums">{{ round(collect($util['rows'])->sum('minutes') / 60, 1) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
