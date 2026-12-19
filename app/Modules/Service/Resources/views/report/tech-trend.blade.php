{{-- ⭐ সার্ভিসের ফাঁক 166 — টেকনিশিয়ানের মাসে মাসে KPI ([[TechTrendController]]) --}}
@php
    use App\Modules\Service\Support\ServiceRowMenu;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\HtmlString;

    $show = function (?array $cell, string $metric): string {
        $v = $cell[$metric] ?? null;
        if ($v === null) {
            return $metric === 'done' && $cell !== null ? '0' : '—';
        }

        return $metric === 'comeback_rate' ? $v.'%' : (string) $v;
    };
    $monthLabel = fn (string $m) => Carbon::createFromFormat('Y-m-d', $m.'-01')->translatedFormat('M Y');

    $trendColumns = [['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '13rem']];
    foreach ($trend['months'] as $m) {
        $trendColumns[] = ['key' => 'm_'.$m, 'label' => $monthLabel($m), 'width' => '6rem', 'align' => 'end',
            'render' => fn ($r) => new HtmlString('<span data-month="'.e($m).'">'.e($show($r['months'][$m] ?? null, $metric)).'</span>')];
    }
    // ⭐ ফাঁক 168 — মাসে মাসে কী আসছে (জমা নেওয়া কাজ)
    $mixName = fn ($r) => $by === 'device_type' && $r['key'] !== '…' ? __('service::field.device_type_is.'.$r['key']) : (string) $r['key'];
    $mixColumns = [['key' => 'key', 'label' => __('service::field.mix_by_is.'.$by), 'width' => '12rem', 'render' => $mixName]];
    foreach ($mix['months'] as $m) {
        $mixColumns[] = ['key' => 'm_'.$m, 'label' => $monthLabel($m), 'width' => '6rem', 'align' => 'end',
            'render' => fn ($r) => new HtmlString('<span data-mix-month="'.e($m).'">'.e((string) ($r['months'][$m] ?: '')).'</span>')];
    }
    $mixColumns[] = ['key' => 'total', 'label' => __('service::field.total'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['total']];

    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::one('metric', __('service::field.tech_trend_metric'),
            collect(\App\Modules\Service\Http\Controllers\TechTrendController::METRICS)->mapWithKeys(fn ($m) => [$m => __('service::field.tech_trend_metric_is.'.$m)])->all(), $metric),
        \App\Core\ListFilter\Facets::one('months', __('service::field.tech_trend_months'), ['3' => '3', '6' => '6', '12' => '12'], (string) $months),
        \App\Core\ListFilter\Facets::one('by', __('service::field.mix_by'), ['device_type' => __('service::field.mix_by_is.device_type'), 'brand' => __('service::field.mix_by_is.brand')], $by),
    ]);
    $techMenu = fn ($r) => ServiceRowMenu::render(ServiceRowMenu::build((string) $r['technician'], __('service::field.tech_trend_metric_is.'.$metric), null, (string) $r['technician']));
    $mixMenu = fn ($r) => ServiceRowMenu::render(ServiceRowMenu::build($mixName($r), (string) $r['total'], null, null));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.tech_trend') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.tech_trend')" :subtitle="__('service::field.tech_trend_hint')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-tech-trend="{{ $metric }}" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.tech_trend_metric_is.'.$metric)" :count="(string) count($trend['rows'])" :columns="$trendColumns" />
        </form>
        <x-ui.table :row-menu="$techMenu" :empty="__('service::message.no_rows')" :rows="collect($trend['rows'])" :compact="\App\Core\Support\Ui::compact()" :columns="$trendColumns"
                    :row-attributes="fn ($r) => ['data-tech-trend-row' => $r['technician']]" />
    </div>

    <div data-boxed data-intake-mix="{{ $by }}" class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.mix_title')" :count="(string) count($mix['rows'])" :columns="$mixColumns" />
        <x-ui.table :row-menu="$mixMenu" :empty="__('service::message.no_rows')" :rows="collect($mix['rows'])" :compact="\App\Core\Support\Ui::compact()" :columns="$mixColumns"
                    :row-attributes="fn ($r) => ['data-mix-row' => $r['key']]" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
