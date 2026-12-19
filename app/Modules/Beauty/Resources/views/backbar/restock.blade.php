{{-- ⭐ বিউটি — ব্যাকবারে মাল তোলা ([[BackbarRestockController]]): রেসিপির মাল, প্রধান গুদামে আর ব্যাকবারে কত; সংখ্যা লিখলে Inventory-র স্থানান্তর (§13-66) --}}
@php
    // quantities, not money: up to 3 places, trailing zeros dropped
    $num = fn ($v) => rtrim(rtrim(bcadd((string) ($v ?? '0'), '0', 3), '0'), '.');
    $columns = [
        ['key' => 'name_en', 'label' => __('beauty::backbar.f.product'), 'width' => '16rem', 'render' => fn ($p) => $p->name()],
        ['key' => 'main_qty', 'label' => __('beauty::backbar.f.main'), 'width' => '8rem', 'numeric' => true, 'render' => fn ($p) => $num($p->main_qty)],
        ['key' => 'backbar_qty', 'label' => __('beauty::backbar.f.backbar'), 'width' => '8rem', 'numeric' => true, 'render' => fn ($p) => $num($p->backbar_qty)],
        ['key' => 'per_service', 'label' => __('beauty::backbar.f.per_service'), 'width' => '8rem', 'numeric' => true, 'render' => fn ($p) => $num($p->per_service)],
        ['key' => 'short', 'label' => __('beauty::backbar.f.state'), 'width' => '8rem',
         'render' => fn ($p) => view('beauty::shop-floor._badge', ['tone' => $p->short ? 'danger' : 'success', 'text' => __($p->short ? 'beauty::backbar.short' : 'beauty::backbar.enough')])],
        ['key' => 'move', 'label' => __('beauty::backbar.f.move'), 'width' => '8rem', 'render' => fn ($p) => view('beauty::backbar._qty', ['product' => $p])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::backbar.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::backbar.title')" :subtitle="($branches[$branch] ?? '').($main ? ' · '.$main->name_en.' → '.($backbar?->name_en ?? '—') : '')" />

    <x-ui.errors />

    @if ($backbar !== null && $main !== null)
        <form method="POST" action="{{ route('beauty.backbar.restock.store') }}" id="backbar-restock" data-backbar-restock>
            @csrf
            <input type="hidden" name="branch_id" value="{{ $branch }}">
        </form>
    @endif
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-backbar-stock class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-backbar-filter>
            <x-ui.toolbar :title="__('beauty::backbar.title')" :count="(string) $rows->total()" :columns="$columns" :search="false" :sort="['name' => __('beauty::lists.sort.name'), 'recent' => __('beauty::lists.sort.recent')]" :facets="$filters" view>
                <x-slot:actions>
                    @if ($backbar !== null && $main !== null)
                        <x-ui.button type="submit" form="backbar-restock" tone="primary">{{ __('beauty::backbar.submit') }}</x-ui.button>
                    @endif
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        @if ($backbar === null || $main === null)
            <x-ui.empty-state :message="__($backbar === null ? 'beauty::backbar.no_backbar' : 'beauty::backbar.no_main')" />
        @else
            <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::backbar.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::backbar($r)])" />
            <x-ui.list-totals :rows="$rows" :columns="$columns" />
            <x-ui.pager :rows="$rows" />
        @endif
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
