{{-- ⭐ সার্ভিসের ফাঁক ২১৬ — KPI পাতা ([[KpiController]]) --}}
@php
    $money = ['revenue', 'avg_ticket'];
    $pct = ['promise_kept', 'stages_on_time', 'first_time_fix', 'field_ftf', 'comeback_rate'];
    $hours = ['tat_avg', 'tat_median'];
    $show = function (string $k, mixed $v) use ($money, $pct, $hours): string {
        if ($v === null) {
            return '—';
        }
        if (in_array($k, $money, true)) {
            return \App\Core\Support\Money::format((string) $v);
        }

        return in_array($k, $pct, true) ? $v.'%' : (in_array($k, $hours, true) ? __('service::field.kpi_hours', ['n' => $v]) : (string) $v);
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.kpi_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.kpi_title')" :subtitle="__('service::field.kpi_vs', ['from' => $kpi['prev_from']->format('d/m/Y'), 'to' => $kpi['prev_to']->format('d/m/Y')])" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        @error('from')<p class="w-full text-sm text-(--color-danger)">{{ $message }}</p>@enderror
    </form>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-kpi-tiles>
        @foreach ($kpi['now'] as $k => $v)
            @php($c = $kpi['change'][$k])
            <section data-boxed data-kpi="{{ $k }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_tile_is.'.$k) }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $show($k, $v) }}</p>
                <p class="mt-1 text-xs text-(--color-ink-muted)">
                    {{ __('service::field.kpi_before', ['v' => $show($k, $kpi['before'][$k] ?? null)]) }}
                    @if ($c['delta'] !== null && $c['good'] !== null)
                        <x-ui.badge :tone="$c['good'] ? 'success' : 'danger'">{{ bccomp($c['delta'], '0', 2) > 0 ? '▲' : '▼' }} {{ ltrim($c['delta'], '-') }}</x-ui.badge>
                    @endif
                </p>
            </section>
        @endforeach
    </div>
</x-layouts.app>
