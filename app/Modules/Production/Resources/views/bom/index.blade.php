{{-- ⭐ BOM-এর তালিকা — উপকরণের তালিকা, সংস্করণসহ (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬) --}}
@php
    $columns = [
        ['key' => 'code', 'label' => __('production::field.code'), 'width' => '9rem',
         'render' => fn ($b) => $b->code.' · v'.$b->version],
        ['key' => 'product_id', 'label' => __('production::field.product'), 'width' => '18rem',
         'render' => fn ($b) => $b->product?->name()],
        ['key' => 'yield_qty', 'label' => __('production::field.yield_qty'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($b) => rtrim(rtrim((string) $b->yield_qty, '0'), '.')],
        ['key' => 'input_count', 'label' => __('production::field.inputs'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($b) => (string) $b->input_count],
        ['key' => 'is_active', 'label' => __('production::field.state'), 'width' => '8rem',
         'render' => fn ($b) => $b->is_active ? __('production::field.active') : __('production::field.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.boms') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('production::menu.boms')"
                          :count="trans_choice('production::message.bom_count', $boms->total(), ['count' => $boms->total()])"
                          :columns="$columns"
                          :search-placeholder="__('production::field.bom_search')"
                          :sort="$sortOptions" :facets="$filters">
                <x-slot:actions>
                    @can('production.bom.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('production.bom.create')">
                            {{ __('production::action.new_bom') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('production::message.no_boms')"
            :rows="$boms"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns"
            :row-menu="fn ($b) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::bom($b)])" />

        <x-ui.pager :rows="$boms" />
        <x-ui.list-totals :rows="$boms" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
