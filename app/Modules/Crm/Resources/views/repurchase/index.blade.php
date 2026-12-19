{{-- ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানো ([[RepurchaseController]], [[Repurchase]]) --}}
@php
    $columns = [
        ['key' => 'category', 'label' => __('crm::repurchase.category'), 'render' => fn ($r) => $r->category ? ($r->category->name_bn ?: $r->category->name_en) : '—'],
        ['key' => 'days', 'label' => __('crm::repurchase.days'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r->days],
        ['key' => 'owner', 'label' => __('crm::repurchase.owner'), 'width' => '10rem', 'render' => fn ($r) => $r->owner?->name ?? '—'],
        ['key' => 'state', 'label' => __('crm::repurchase.state'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->is_active ? 'success' : 'draft', 'text' => $r->is_active ? __('crm::repurchase.on') : __('crm::repurchase.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::repurchase.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::repurchase.title')" :subtitle="__('crm::repurchase.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-repurchase-totals class="mb-4 text-sm">{{ __('crm::repurchase.totals', $totals) }}</p>

<div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['oldest', 'newest'])" :title="__('crm::repurchase.title')"
                          :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$rules" :columns="$columns" :row-attributes="fn ($r) => ['data-repurchase-rule' => $r->public_id]" :row-menu="fn ($r) => view('crm::repurchase.row-menu', ['r' => $r])" :empty="__('crm::repurchase.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rules" /></div>
    <x-ui.list-totals :rows="$rules" :columns="$columns" />
    </div>

    <form method="POST" action="{{ route('crm.repurchase.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-4">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-4">{{ __('crm::repurchase.new_rule') }}</h2>
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::repurchase.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.select name="category_id" :label="__('crm::repurchase.category')" :options="$categories" :selected="old('category_id')" required />
        <x-ui.field name="days" type="number" min="1" max="{{ \App\Modules\Crm\Services\Repurchase::MOST_DAYS }}" :label="__('crm::repurchase.days')" :value="old('days', 30)" required />
        <x-ui.select name="owner_user_id" :label="__('crm::repurchase.owner')" :options="$people" :selected="old('owner_user_id')" required />
        <p class="text-xs text-(--color-ink-muted) sm:col-span-2 xl:col-span-4">{{ __('crm::repurchase.no_sms') }}</p>
        <div class="sm:col-span-2 xl:col-span-4">
            <x-ui.button type="submit" tone="primary">{{ __('crm::repurchase.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
