{{-- ⭐ উৎপাদন আদেশের তালিকা — ছাঁকনি: পরিকল্পিত · চলছে · বন্ধ (· বাতিল); প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬ --}}
@php
    use App\Core\Support\DateFormat;

    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');

    $columns = [
        ['key' => 'document_no', 'label' => __('production::field.document_no'), 'width' => '10rem',
         'render' => fn ($o) => $o->document_no],
        ['key' => 'planned_on', 'label' => __('production::field.planned_on'), 'width' => '8rem',
         'render' => fn ($o) => DateFormat::format($o->planned_on)],
        ['key' => 'product_id', 'label' => __('production::field.product'), 'width' => '16rem',
         'render' => fn ($o) => $o->product?->name()],
        ['key' => 'bom_id', 'label' => __('production::field.bom'), 'width' => '8rem',
         'render' => fn ($o) => $o->bom ? $o->bom->code.' v'.$o->bom->version : ''],
        ['key' => 'warehouse_id', 'label' => __('production::field.warehouse'), 'width' => '10rem',
         'render' => fn ($o) => $o->warehouse?->name()],
        ['key' => 'planned_qty', 'label' => __('production::field.planned_qty'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($o) => $qty($o->planned_qty)],
        ['key' => 'made_qty', 'label' => __('production::field.made_qty'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($o) => $qty($o->made_qty)],
        ['key' => 'status', 'label' => __('production::field.status'), 'width' => '8rem',
         'render' => fn ($o) => __('production::field.status_'.$o->status)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.orders') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('production::menu.orders')"
                          :count="trans_choice('production::message.order_count', $orders->total(), ['count' => $orders->total()])"
                          :columns="$columns"
                          :search-placeholder="__('production::field.order_search')"
                          :sort="$sortOptions" :facets="$filters">
                <x-slot:actions>
                    @can('production.order.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('production.order.create')">
                            {{ __('production::action.new_order') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('production::message.no_orders')"
            :rows="$orders"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns"
            :row-menu="fn ($o) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::order($o)])" />

        <x-ui.pager :rows="$orders" />
        <x-ui.list-totals :rows="$orders" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
