{{-- ⭐ দোকানের তালিকা — সেলস ইন্টেলিজেন্স ধাপ ২ (মালিক "ok", ১ ডিসেম্বর ২০২৬); পুরো মান-বার, সারির কাজ কেবল ⋯ --}}
@php
    $link = fn ($o, string $text) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.outlets.edit', $o)).'">'.e($text).'</a>');
    $columns = [
        ['key' => 'code', 'label' => __('sales_intel::field.code'), 'width' => '8rem', 'render' => fn ($o) => $link($o, $o->code)],
        ['key' => 'name', 'label' => __('sales_intel::field.name'), 'render' => fn ($o) => $link($o, $o->name)],
        ['key' => 'keeper', 'label' => __('sales_intel::field.keeper_phone'),
         'render' => fn ($o) => trim(($o->keeper_name ?? '').($o->phone ? ' · '.$o->phone : ''), ' ·') ?: '—'],
        ['key' => 'kind', 'label' => __('sales_intel::field.kind'), 'width' => '8rem', 'render' => fn ($o) => __('sales_intel::message.kind.'.$o->kind)],
        ['key' => 'distributor', 'label' => __('sales_intel::field.distributor'), 'render' => fn ($o) => $o->distributor?->name ?? '—'],
        ['key' => 'route', 'label' => __('sales_intel::field.route'),
         'render' => fn ($o) => $o->route ? $o->route->name.($o->route_sequence ? ' · #'.$o->route_sequence : '') : '—'],
        ['key' => 'status', 'label' => __('sales_intel::field.status'), 'width' => '7rem',
         'render' => fn ($o) => $o->is_active ? __('sales_intel::message.active') : __('sales_intel::message.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.outlets') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.outlets')"
                :count="trans_choice('sales_intel::message.outlet_count', $outlets->total(), ['count' => $outlets->total()])"
                :columns="$columns" :search-placeholder="__('sales_intel::message.outlet_search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'code', 'newest'])" :facets="$filters" view>
                <x-slot:actions>
                    @can('sales_intel.master.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.outlets.create')">{{ __('sales_intel::action.new_outlet') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::message.no_outlets')"
            :rows="$outlets" :columns="$columns" />
        <x-ui.pager :rows="$outlets" />
        <x-ui.list-totals :rows="$outlets" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
