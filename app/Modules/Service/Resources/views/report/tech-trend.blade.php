{{-- ⭐ সার্ভিসের ফাঁক ১৬৬ — টেকনিশিয়ানের মাসে মাসে KPI ([[TechTrendController]]) --}}
@php
    $th = 'px-2 py-1.5 text-start text-xs font-medium text-(--color-ink-muted)';
    $td = 'px-2 py-1.5 tabular-nums';
    $show = function (?array $cell, string $metric): string {
        $v = $cell[$metric] ?? null;
        if ($v === null) {
            return $metric === 'done' && $cell !== null ? '0' : '—';
        }

        return $metric === 'comeback_rate' ? $v.'%' : (string) $v;
    };
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.tech_trend') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.tech_trend')" :subtitle="__('service::field.tech_trend_hint')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.select name="metric" :label="__('service::field.tech_trend_metric')" :selected="$metric"
            :options="collect(\App\Modules\Service\Http\Controllers\TechTrendController::METRICS)->mapWithKeys(fn ($m) => [$m => __('service::field.tech_trend_metric_is.'.$m)])->all()" /></div>
        <div class="w-32"><x-ui.select name="months" :label="__('service::field.tech_trend_months')" :selected="(string) $months"
            :options="['3' => '3', '6' => '6', '12' => '12']" /></div>
        <div class="w-44"><x-ui.select name="by" :label="__('service::field.mix_by')" :selected="$by"
            :options="['device_type' => __('service::field.mix_by_is.device_type'), 'brand' => __('service::field.mix_by_is.brand')]" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-tech-trend="{{ $metric }}" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="w-full text-sm">
            <thead><tr>
                <th class="{{ $th }}">{{ __('service::field.technician') }}</th>
                @foreach ($trend['months'] as $m)
                    <th class="{{ $th }} text-end">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $m.'-01')->translatedFormat('M Y') }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse ($trend['rows'] as $r)
                    <tr class="border-t border-(--color-border)" data-tech-trend-row="{{ $r['technician'] }}">
                        <td class="px-2 py-1.5">{{ $r['technician'] }}</td>
                        @foreach ($trend['months'] as $m)
                            <td class="{{ $td }} text-end" data-month="{{ $m }}">{{ $show($r['months'][$m] ?? null, $metric) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($trend['months']) + 1 }}" class="px-2 py-3 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- ⭐ ফাঁক ১৬৮ — মাসে মাসে কী আসছে (জমা নেওয়া কাজ) --}}
    <section data-boxed data-intake-mix="{{ $by }}" class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.mix_title') }}</h2>
        <table class="w-full text-sm">
            <thead><tr>
                <th class="{{ $th }}">{{ __('service::field.mix_by_is.'.$by) }}</th>
                @foreach ($mix['months'] as $m)
                    <th class="{{ $th }} text-end">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $m.'-01')->translatedFormat('M Y') }}</th>
                @endforeach
                <th class="{{ $th }} text-end">{{ __('service::field.total') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($mix['rows'] as $r)
                    <tr class="border-t border-(--color-border)" data-mix-row="{{ $r['key'] }}">
                        <td class="px-2 py-1.5">{{ $by === 'device_type' && $r['key'] !== '…' ? __('service::field.device_type_is.'.$r['key']) : $r['key'] }}</td>
                        @foreach ($mix['months'] as $m)
                            <td class="{{ $td }} text-end" data-mix-month="{{ $m }}">{{ $r['months'][$m] ?: '' }}</td>
                        @endforeach
                        <td class="{{ $td }} text-end font-semibold">{{ $r['total'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($mix['months']) + 2 }}" class="px-2 py-3 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.app>
