{{-- ⭐ সার্ভিসের ফাঁক ২১৫ — মাস শেষের মেলানোর তালিকা ([[MonthEndController]]) --}}
@php
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\HtmlString;

    $label = fn ($it) => __('service::field.month_end_is.'.$it['key']);
    $columns = [
        ['key' => 'item', 'label' => __('service::field.month_end_item'), 'width' => '18rem',
         'render' => fn ($it) => Route::has($it['route'])
             ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route($it['route'])).'">'.e($label($it)).'</a>')
             : $label($it)],
        ['key' => 'count', 'label' => __('service::field.month_end_count'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($it) => (string) $it['count']],
        ['key' => 'amount', 'label' => __('service::field.costs_amount'), 'width' => '9rem', 'align' => 'end',
         'render' => fn ($it) => $it['amount'] === null ? '' : \App\Core\Support\Money::format($it['amount'])],
        ['key' => 'state', 'label' => __('service::field.month_end_state'), 'width' => '9rem',
         'render' => fn ($it) => \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', [
             'tone' => $it['count'] === 0 ? 'success' : 'danger',
             'text' => $it['count'] === 0 ? __('service::field.month_end_clear') : __('service::field.month_end_open'),
         ])],
    ];
    $rows = collect($items);
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($it) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(
        $label($it), $it['count'] === 0 ? __('service::field.month_end_clear') : __('service::field.month_end_open'),
        Route::has($it['route']) ? route($it['route']) : null, null));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.month_end_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.month_end_title')" :subtitle="__('service::field.month_end_hint')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-month-end class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.month_end_title')" :count="(string) $rows->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($it) => ['data-month-end-item' => $it['key'], 'data-open' => $it['count']]"
                    :totals="['count' => new HtmlString('<span data-month-end-open>'.e($rows->filter(fn ($it) => $it['count'] > 0)->count().' / '.$rows->count()).'</span>')]"
                    :totals-label="__('service::field.total')" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
