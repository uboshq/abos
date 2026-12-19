{{--
    জ্ঞানভাণ্ডার — খোঁজা আর তালিকা ([[KnowledgeController::index()]])।
--}}
@php
    $columns = [
        ['key' => 'title', 'label' => __('crm::kb.title_label'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.kb.show', $r->id)) . '">' . e($r->title) . '</a>')],
        ['key' => 'category', 'label' => __('crm::kb.category'), 'width' => '10rem', 'render' => fn ($r) => $r->category ?? '-'],
        ['key' => 'status', 'label' => __('crm::kb.status_label'), 'width' => '7rem', 'render' => fn ($r) => __('crm::kb.status.' . $r->status)],
        ['key' => 'for_customers', 'label' => __('crm::kb.for_customers_short'), 'width' => '6rem', 'render' => fn ($r) => $r->for_customers ? '✓' : '-'],
        ['key' => 'helpful', 'label' => __('crm::kb.helpful'), 'width' => '6rem', 'render' => fn ($r) => $r->helpful . ' / ' . $r->not_helpful],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::kb.kb') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::kb.kb')" :subtitle="__('crm::kb.note')" />
    </x-slot:header>
    @endunless

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'name_az', 'oldest'])" :title="__('crm::kb.kb')"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::kb.note') : null"
                          :columns="$columns" :search-placeholder="__('crm::kb.search')"
                          :share="false" :print="false">
                <x-slot:actions>
                    @if ($canManage)
                        <x-ui.button tone="primary" icon="plus" :href="route('crm.kb.create')">{{ __('crm::kb.new') }}</x-ui.button>
                    @endif
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.kb.show', $r->id)" :rows="$articles" :columns="$columns"
                    :empty="$q !== '' ? __('core.empty.no_results') : __('crm::kb.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$articles" /></div>
    <x-ui.list-totals :rows="$articles" :columns="$columns" />
</x-layouts.app>
