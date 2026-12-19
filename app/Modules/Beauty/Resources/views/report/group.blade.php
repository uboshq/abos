{{-- ⭐ বিউটি — গ্রুপের এক পাতা ([[GroupReportController]], [[BeautyGroupReport]]): কোম্পানি ধরে এক সারি, নিচে যোগ; খাতা মেশে না --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::group.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::group.title')" :subtitle="$from->format('d/m/Y').' — '.$to->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2" data-group-filter>
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::group.from') }}</span>
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::group.to') }}</span>
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::group.show') }}</x-ui.button>
    </form>

    <section data-boxed data-group-companies class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
        <table class="ui-list w-full">
            <thead><tr>
                <th>{{ __('beauty::group.company') }}</th><th class="num">{{ __('beauty::group.service') }}</th><th class="num">{{ __('beauty::group.product') }}</th>
                <th class="num">{{ __('beauty::group.billed') }}</th><th class="num">{{ __('beauty::group.bills') }}</th><th class="num">{{ __('beauty::group.booked') }}</th>
                <th class="num">{{ __('beauty::group.served') }}</th><th class="num">{{ __('beauty::group.no_show') }}</th><th class="num">{{ __('beauty::group.guests') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($companies as $c)
                    <tr data-group-company="{{ $c['id'] }}">
                        <td class="font-medium">{{ $c['name'] }}</td>
                        <td class="num tabular-nums">{{ $money($c['service']) }}</td>
                        <td class="num tabular-nums">{{ $money($c['product']) }}</td>
                        <td class="num tabular-nums">{{ $money($c['billed']) }}</td>
                        <td class="num tabular-nums">{{ $c['bills'] }}</td>
                        <td class="num tabular-nums">{{ $c['booked'] }}</td>
                        <td class="num tabular-nums">{{ $c['served'] }}</td>
                        <td class="num tabular-nums">{{ $c['no_show'] }} ({{ $c['no_show_rate'] }}%)</td>
                        <td class="num tabular-nums">{{ $c['guests'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-(--color-ink-muted)">{{ __('beauty::group.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="count($companies)" :totals="[
            ['label' => __('beauty::group.billed'), 'value' => $money($total['billed']), 'tone' => 'ok'],
            ['label' => __('beauty::group.booked'), 'value' => (string) $total['booked']],
            ['label' => __('beauty::group.no_show'), 'value' => $total['no_show'].' ('.$total['no_show_rate'].'%)', 'tone' => 'bad'],
        ]" />
    </section>
</x-layouts.app>
