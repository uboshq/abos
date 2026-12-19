{{-- ⭐ সার্ভিসের ফাঁক 230 — টেকনিশিয়ানের ব্যবহার, 12 সপ্তাহ ([[KpiExtras::utilisation()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [['key' => 'technician', 'label' => __('service::kpix.util_tech'), 'width' => '13rem']];
    foreach ($util['weeks'] as $w) {
        $columns[] = ['key' => 'w_'.$w, 'label' => \Illuminate\Support\Carbon::parse($w)->format('d/m'), 'width' => '5rem', 'align' => 'end',
            'render' => fn ($r) => new HtmlString('<span data-util-week="'.e((string) $w).'">'.e($r['weeks'][$w] === null ? '—' : $r['weeks'][$w].'%').'</span>')];
    }
    $columns[] = ['key' => 'hours', 'label' => __('service::kpix.util_hours'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) round($r['minutes'] / 60, 1)];
    $rows = collect($util['rows']);
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $r['technician'], (string) round($r['minutes'] / 60, 1), null, (string) $r['technician']));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::kpix.util_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::kpix.util_title')" :subtitle="__('service::kpix.util_hint', ['h' => intdiv($util['capacity_minutes'], 60)])" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-utilisation class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::kpix.util_title')" :count="(string) $rows->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::kpix.util_none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($r) => ['data-util-row' => true]"
                    :totals="$rows->isEmpty() ? [] : ['hours' => (string) round($rows->sum('minutes') / 60, 1)]" :totals-label="__('service::kpix.util_total')" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
