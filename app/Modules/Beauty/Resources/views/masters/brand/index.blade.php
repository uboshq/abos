{{-- The salon's brands ([[BrandController]]) - name, web address of the booking pages, how many branches use it --}}
@php
    use Illuminate\Support\HtmlString;

    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\BrandListFilters;

    // this page sits behind beauty.settings - whoever sees it may change it
    $rowMenu = fn ($b) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        (string) $b->name_en, BeautyRowMenus::state((bool) $b->active),
        route('beauty.brand.edit', $b->public_id), (string) $b->name_en, [
            BeautyRowMenus::edit(route('beauty.brand.edit', $b->public_id), true),
            BeautyRowMenus::toggle(route('beauty.brand.active', $b->public_id), (bool) $b->active, true),
            BeautyRowMenus::deleteKept(),
        ])]);
    $columns = [
        ['key' => 'name_en', 'label' => __('beauty::master.brands.name'), 'width' => '14rem', 'render' => fn ($b) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.brand.edit', $b->public_id)).'">'.e($b->name_en).'</a>'
            .($b->name_bn ? '<span class="block text-xs text-(--color-ink-muted)">'.e($b->name_bn).'</span>' : ''))],
        ['key' => 'booking_slug', 'label' => __('beauty::master.brands.address'), 'width' => '18rem', 'render' => fn ($b) => $b->active
            ? new HtmlString('<a class="font-mono text-xs text-(--color-link) hover:underline" target="_blank" rel="noopener" href="'.e(route('beauty.public.book', $b->booking_slug)).'">/book/'.e($b->booking_slug).'</a>')
            : '/book/'.$b->booking_slug],
        ['key' => 'branches', 'label' => __('beauty::master.brands.branches'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($b) => (string) ($branchCount[$b->id] ?? 0)],
        ['key' => 'state', 'label' => __('beauty::list.filter.state'), 'width' => '7rem', 'render' => fn ($b) => $b->active ? __('beauty::list.state.on') : __('beauty::list.state.off')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.brands') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::menu.brands')">
    <div data-boxed data-brand-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::menu.brands')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::list.search.brand')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(BrandListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    @can('beauty.settings')
                        <x-ui.button tone="primary" icon="plus" :href="route('beauty.brand.create')">{{ __('beauty::master.brands.new') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::master.brands.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
    <p class="mt-3 text-sm text-(--color-ink-muted)">{{ __('beauty::master.brands.lead') }}
        <a class="text-(--color-link) hover:underline" href="{{ route('beauty.branch.index') }}">{{ __('beauty::menu.branches') }}</a></p>
</x-layouts.app>
