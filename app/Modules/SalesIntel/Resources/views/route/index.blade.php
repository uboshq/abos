{{-- ⭐ রুটের তালিকা — সেলস ইন্টেলিজেন্স ধাপ ২ (মালিক "ok", ১ ডিসেম্বর ২০২৬); পুরো মান-বার, সারির কাজ কেবল ⋯ --}}
@php
    $link = fn ($r, string $text) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.routes.edit', $r)).'">'.e($text).'</a>');
    $columns = [
        ['key' => 'code', 'label' => __('sales_intel::field.code'), 'width' => '8rem', 'render' => fn ($r) => $link($r, $r->code)],
        ['key' => 'name', 'label' => __('sales_intel::field.name'), 'render' => fn ($r) => $link($r, $r->name)],
        ['key' => 'distributor', 'label' => __('sales_intel::field.distributor'), 'render' => fn ($r) => $r->distributor?->name ?? '—'],
        ['key' => 'sr', 'label' => __('sales_intel::field.sr'), 'render' => fn ($r) => $r->sr?->name ?? '—'],
        ['key' => 'weekday', 'label' => __('sales_intel::field.weekday'), 'width' => '8rem',
         'render' => fn ($r) => $r->weekday ? __('sales_intel::message.weekday.'.$r->weekday) : '—'],
        ['key' => 'outlets', 'label' => __('sales_intel::field.outlet_count'), 'numeric' => true, 'width' => '8rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.outlets.index', ['route' => $r->id])).'">'.e((string) $r->outlets_count).'</a>')],
        ['key' => 'status', 'label' => __('sales_intel::field.status'), 'width' => '7rem',
         'render' => fn ($r) => $r->is_active ? __('sales_intel::message.active') : __('sales_intel::message.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.routes') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.routes')"
                :count="trans_choice('sales_intel::message.route_count', $routes->total(), ['count' => $routes->total()])"
                :columns="$columns" :search-placeholder="__('sales_intel::message.route_search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'code', 'newest'])" :facets="$filters" view>
                <x-slot:actions>
                    @can('sales_intel.master.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.routes.create')">{{ __('sales_intel::action.new_route') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::message.no_routes')"
            :rows="$routes" :columns="$columns" />
        <x-ui.pager :rows="$routes" />
        <x-ui.list-totals :rows="$routes" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
