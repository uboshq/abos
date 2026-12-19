{{-- ⭐ বিউটি B1 — শাখার প্রোফাইল-তালিকা ([[BranchProfileController::index()]]) --}}
@php
    use Illuminate\Support\HtmlString;
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\BranchListFilters;

    // ⭐ সারির ⋮ — দেখুন/ইতিহাস · প্রোফাইল সম্পাদনা, অনলাইন বুকিংয়ের লিংক; শাখা খোলা-বন্ধ মূল সেটিংসে (মুছুন ধূসর)
    $rowMenu = fn ($b) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        trim(($b->code ? $b->code.' · ' : '').$b->name()), BeautyRowMenus::state((bool) $b->is_active),
        route('beauty.branch.edit', $b->public_id), (string) ($b->code ?: $b->name()), [
            BeautyRowMenus::edit(route('beauty.branch.edit', $b->public_id), true),
            ['label' => __('beauty::online.title'), 'icon' => 'link', 'url' => route('beauty.book_now')],
            BeautyRowMenus::deleteKept(),
        ])]);

    $days = fn ($p) => $p === null ? 0 : count(array_filter(array_intersect_key(json_decode((string) $p->getRawOriginal('opens'), true) ?: [], array_flip(['0', '1', '2', '3', '4', '5', '6']))));
    $columns = [
        ['key' => 'name', 'label' => __('beauty::master.branch_word'), 'width' => '14rem', 'render' => fn ($b) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.branch.edit', $b->public_id)).'">'.e($b->name()).'</a>')],
        ['key' => 'brand', 'label' => __('beauty::master.brand'), 'width' => '9rem', 'render' => fn ($b) => $brands->get($profiles->get($b->id)?->brand_id)?->name_en],
        ['key' => 'days', 'label' => __('beauty::master.branch.open_days'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($b) => $profiles->has($b->id) ? (string) $days($profiles->get($b->id)) : __('beauty::master.branch.not_set')],
        ['key' => 'online', 'label' => __('beauty::master.branch.online_window'), 'width' => '12rem', 'render' => fn ($b) => $profiles->has($b->id)
            ? __('beauty::master.branch.window', ['lead' => $profiles->get($b->id)->booking_lead_min, 'days' => $profiles->get($b->id)->booking_horizon_days]) : null],
        ['key' => 'female', 'label' => __('beauty::master.branch.female_only'), 'width' => '7rem', 'render' => fn ($b) => $profiles->get($b->id)?->female_only ? '✓' : null],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.branches') }}</x-slot:title>
    <p class="mb-3 text-sm"><a href="{{ route('beauty.book_now') }}" class="text-(--color-link) hover:underline" data-book-now-page>{{ __('beauty::online.title') }} →</a></p>
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::menu.branches')">
    <div data-boxed data-branch-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::menu.branches')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::list.search.branch')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(BranchListFilters::SORTS))"
                :facets="$filters" view />
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::master.nothing_yet')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
