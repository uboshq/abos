{{-- ⭐ বিউটি — ব্যাকবারে মাল তোলা ([[BackbarRestockController]]): রেসিপির মাল, প্রধান গুদামে আর ব্যাকবারে কত; সংখ্যা লিখলে Inventory-র স্থানান্তর (§13-66) --}}
@php
    $num = fn ($v) => \App\Core\Support\Money::format((string) $v);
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

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2" data-backbar-filter>
        <x-ui.select name="branch" :label="__('beauty::backbar.branch')" :options="$branches" :selected="$branch" />
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::backbar.show') }}</x-ui.button>
    </form>
    <x-ui.errors />

    @if ($backbar === null || $main === null)
        <x-ui.empty-state :message="__($backbar === null ? 'beauty::backbar.no_backbar' : 'beauty::backbar.no_main')" />
    @else
        <form method="POST" action="{{ route('beauty.backbar.restock.store') }}" id="backbar-restock" data-backbar-restock>
            @csrf
            <input type="hidden" name="branch_id" value="{{ $branch }}">
        </form>
        <div data-boxed data-backbar-stock class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('beauty::backbar.title')" :count="(string) $rows->total()" :columns="$columns" :search="false" :filter="false" />
            <x-ui.table :empty="__('beauty::backbar.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::backbar($r)])" />
            <x-ui.list-totals :rows="$rows" :columns="$columns" />
            <x-ui.pager :rows="$rows" />
        </div>
        <x-ui.button type="submit" form="backbar-restock" tone="primary">{{ __('beauty::backbar.submit') }}</x-ui.button>
    @endif
</x-layouts.app>
