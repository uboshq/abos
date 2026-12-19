{{-- ⭐ সার্ভিসের ফাঁক ২০৯ — ভ্যানের ঘাটতি ([[VanShrinkageController]]) --}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;

    $sum = fn (string $key) => (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r[$key], 4), '0');
    $columns = [
        ['key' => 'tech', 'label' => __('service::field.technician'), 'width' => '14rem',
         'render' => fn ($r) => new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.technician.van', ['technician' => $r['tech']->id])).'">'.e($r['tech']->name()).'</a>')],
        ['key' => 'counts', 'label' => __('service::field.shrink_counts'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['counts']],
        ['key' => 'short', 'label' => __('service::field.shrink_short'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($r) => Money::format($r['short'])],
        ['key' => 'over', 'label' => __('service::field.shrink_over'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($r) => Money::format($r['over'])],
        ['key' => 'net', 'label' => __('service::field.shrink_net'), 'width' => '9rem', 'align' => 'end',
         'render' => fn ($r) => \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', ['tone' => bccomp($r['net'], '0', 4) < 0 ? 'danger' : 'success', 'text' => Money::format($r['net'])])],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('service::field.shrink_title'))]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build($r['tech']->name(), Money::format($r['net']), route('service.technician.van', ['technician' => $r['tech']->id]), $r['tech']->name()));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.shrink_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.shrink_title')" :subtitle="__('service::field.shrink_hint').' · '.$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-van-shrinkage class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.shrink_title')" :count="(string) $rows->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($r) => ['data-shrink-row' => $r['tech']->id]"
                    :totals="$rows->isEmpty() ? [] : ['counts' => (string) $rows->sum('counts'), 'short' => new HtmlString('<span data-shrink-total>'.e(Money::format($sum('short'))).'</span>'), 'over' => Money::format($sum('over')), 'net' => Money::format($sum('net'))]"
                    :totals-label="__('service::field.total')" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
