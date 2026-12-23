{{-- ⭐ মান যাচাই — তৈরি মালের পরিদর্শন, উৎস উৎপাদন আদেশ; রায় মজুদের মান-পরীক্ষার পাতায় (প্রোডাকশন স্যুট) --}}
@php
    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
    $columns = [
        ['key' => 'document_no', 'label' => __('production::field.qc_no'), 'width' => '9rem', 'render' => fn ($i) => $i->document_no],
        ['key' => 'order', 'label' => __('production::doc.order'), 'width' => '9rem', 'render' => fn ($i) => $orders->get($i->source_id)?->document_no],
        ['key' => 'product', 'label' => __('production::field.product'), 'width' => '16rem', 'render' => fn ($i) => $i->product?->name()],
        ['key' => 'inspected_on', 'label' => __('production::field.moved_on'), 'width' => '8rem', 'render' => fn ($i) => \App\Core\Support\DateFormat::format($i->inspected_on)],
        ['key' => 'inspected_qty', 'label' => __('production::field.qty'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($i) => $qty($i->inspected_qty)],
        ['key' => 'status', 'label' => __('production::field.status'), 'width' => '9rem', 'render' => fn ($i) => __('inventory::status.qc_'.$i->status)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.qc') }}</x-slot:title>

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('production::menu.qc')"
                          :count="trans_choice('production::message.qc_count', $inspections->total(), ['count' => $inspections->total()])"
                          :columns="$columns"
                          :search-placeholder="__('production::field.qc_search')"
                          :sort="$sortOptions" :facets="$filters" />
        </form>

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('production::message.no_inspections')"
            :rows="$inspections"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns"
            :row-menu="fn ($i) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::inspection($i, $orders->get($i->source_id))])" />

        <x-ui.pager :rows="$inspections" />
        <x-ui.list-totals :rows="$inspections" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
