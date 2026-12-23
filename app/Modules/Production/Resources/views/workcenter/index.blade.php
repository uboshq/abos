{{-- ⭐ কাজের জায়গার তালিকা — মেশিন, লাইন, হাতের কাজ; ঘণ্টায় শ্রম আর মেশিনের হার (প্রোডাকশন স্যুট ধাপ ৪) --}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v);
    $columns = [
        ['key' => 'code', 'label' => __('production::field.wc_code'), 'width' => '8rem', 'render' => fn ($c) => $c->code],
        ['key' => 'name_en', 'label' => __('production::field.wc_name'), 'width' => '16rem', 'render' => fn ($c) => $c->name()],
        ['key' => 'kind', 'label' => __('production::field.wc_kind'), 'width' => '8rem', 'render' => fn ($c) => __('production::field.wc_kind_'.$c->kind)],
        ['key' => 'labour_rate', 'label' => __('production::field.labour_rate'), 'width' => '8rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($c) => $money($c->labour_rate)],
        ['key' => 'machine_rate', 'label' => __('production::field.machine_rate'), 'width' => '8rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($c) => $money($c->machine_rate)],
        ['key' => 'is_active', 'label' => __('production::field.state'), 'width' => '7rem',
         'render' => fn ($c) => $c->is_active ? __('production::field.active') : __('production::field.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.work_centers') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('production::menu.work_centers')"
                          :count="trans_choice('production::message.wc_count', $centers->total(), ['count' => $centers->total()])"
                          :columns="$columns"
                          :search-placeholder="__('production::field.wc_search')"
                          :sort="$sortOptions" :facets="$filters">
                <x-slot:actions>
                    @can('production.bom.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('production.workcenter.create')">
                            {{ __('production::action.new_work_center') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('production::message.no_work_centers')"
            :rows="$centers"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns"
            :grand="$grand"
            :row-menu="fn ($c) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::workCenter($c)])" />

        <x-ui.pager :rows="$centers" />
        <x-ui.list-totals :rows="$centers" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
