{{-- ⭐ সার্ভিসের ফাঁক ১৪৯ — দামের তালিকার দাম বদলের ইতিহাস ([[PriceHistoryController]]) --}}
@php
    use App\Core\Support\Money;

    $money = fn ($v) => $v === null || $v === '' ? '—' : Money::format((string) $v);
    $columns = [
        ['key' => 'created_at', 'label' => __('service::field.price_changed_on'), 'width' => '10rem', 'render' => fn ($c) => $c->created_at?->format('d/m/Y H:i')],
        ['key' => 'audit_trail_id', 'label' => __('service::field.price_name'), 'width' => '16rem',
         'render' => fn ($c) => ($i = $items->get((int) $c->trail?->auditable_id)) ? trim($i->name.' · '.trim($i->brand.' '.$i->model), ' ·') : '#'.$c->trail?->auditable_id],
        ['key' => 'field', 'label' => __('service::field.price_changed_field'), 'width' => '8rem', 'render' => fn ($c) => __('service::field.'.$c->field)],
        ['key' => 'old_value', 'label' => __('service::field.price_old'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($c) => $money($c->old_value)],
        ['key' => 'new_value', 'label' => __('service::field.price_new'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($c) => $money($c->new_value)],
        ['key' => 'user', 'label' => __('service::field.price_changed_by'), 'width' => '10rem', 'render' => fn ($c) => $c->trail?->user?->name ?? '—'],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('service::field.price_changed_on'))]);
    $rowMenu = fn ($c) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(($i = $items->get((int) $c->trail?->auditable_id)) ? (string) $i->name : '#'.$c->trail?->auditable_id, __('service::field.'.$c->field), null, $i?->name, [
            $i !== null && auth()->user()?->can('create', \App\Modules\Service\Models\PriceItem::class) ? ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('service.price.edit', ['item' => $i->id])] : null,
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.price_history_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.price_history_title')" :subtitle="__('service::field.price_history_hint')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-price-history class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.price_history_title')" :count="(string) $rows->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
