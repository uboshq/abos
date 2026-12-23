{{-- ⭐ মাপকাঠির ছকের তালিকা — পণ্য ধরে মেঝের মাপ ([[QcSpecController]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬) --}}
@php
    $columns = [
        ['key' => 'code', 'label' => __('production::field.qc_code'), 'width' => '8rem', 'render' => fn ($s) => $s->code],
        ['key' => 'name', 'label' => __('production::field.qc_name'), 'width' => '16rem', 'render' => fn ($s) => $s->name],
        ['key' => 'product_id', 'label' => __('production::field.product'), 'width' => '16rem', 'render' => fn ($s) => $s->product?->name()],
        ['key' => 'lines_count', 'label' => __('production::field.qc_lines'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($s) => $s->lines_count],
        ['key' => 'is_active', 'label' => __('production::field.state'), 'width' => '7rem',
         'render' => fn ($s) => $s->is_active ? __('production::field.active') : __('production::field.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.qc_specs') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('production::menu.qc_specs')"
                          :count="trans_choice('production::message.qc_spec_count', $specs->total(), ['count' => $specs->total()])"
                          :columns="$columns"
                          :search-placeholder="__('production::field.qc_spec_search')"
                          :sort="$sortOptions" :facets="$filters">
                <x-slot:actions>
                    @can('production.bom.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('production.qcspec.create')">
                            {{ __('production::action.new_qc_spec') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('production::message.no_qc_specs')"
            :rows="$specs"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns"
            :row-menu="fn ($s) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::qcSpec($s)])" />

        <x-ui.pager :rows="$specs" />
        <x-ui.list-totals :rows="$specs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
