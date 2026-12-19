{{-- ⭐ CRM পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম ([[SharingController]], [[SharingRules]]) --}}
@php
    $columns = [
        ['key' => 'from', 'label' => __('crm::sharing.from'), 'render' => fn ($r) => $r->fromTeam?->name ?? '—'],
        ['key' => 'to', 'label' => __('crm::sharing.to'), 'render' => fn ($r) => $r->toTeam?->name ?? '—'],
        ['key' => 'branch', 'label' => __('crm::sharing.branch'), 'render' => fn ($r) => $branchNames[$r->branch_id] ?? '—'],
        ['key' => 'access', 'label' => __('crm::sharing.access'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->access === 'edit' ? 'pending' : 'info', 'text' => __('crm::sharing.access_'.$r->access)])],
        ['key' => 'state', 'label' => __('crm::sharing.state'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->is_active ? 'success' : 'draft', 'text' => $r->is_active ? __('crm::sharing.on') : __('crm::sharing.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::sharing.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::sharing.title')" :subtitle="__('crm::sharing.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-sharing-totals class="mb-4 text-sm">{{ __('crm::sharing.totals', $totals) }}</p>

    <div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (সাজানো, কলাম), ⋮ থেকে চালু/বন্ধ, পাতা, সর্বমোট (ba3) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['oldest', 'newest'])" :title="__('crm::sharing.title')"
                          :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$rules" :columns="$columns" :row-attributes="fn ($r) => ['data-sharing-rule' => $r->public_id]"
                    :row-menu="fn ($r) => view('crm::sharing.row-menu', ['r' => $r])" :empty="__('crm::sharing.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rules" /></div>
    <x-ui.list-totals :rows="$rules" :columns="$columns" />
    </div>

    <form method="POST" action="{{ route('crm.sharing.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-4">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-4">{{ __('crm::sharing.new_rule') }}</h2>
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::sharing.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.select name="from_territory_id" :label="__('crm::sharing.from')" :options="$teams" :selected="old('from_territory_id')" required />
        <x-ui.select name="to_territory_id" :label="__('crm::sharing.to')" :options="$teams" :selected="old('to_territory_id')" required />
        <x-ui.select name="access" :label="__('crm::sharing.access')" :options="['view' => __('crm::sharing.access_view'), 'edit' => __('crm::sharing.access_edit')]" :selected="old('access', 'view')" required />
        <p class="text-xs text-(--color-ink-muted) sm:col-span-2 xl:col-span-4">{{ __('crm::sharing.walls') }}</p>
        <div class="sm:col-span-2 xl:col-span-4">
            <x-ui.button type="submit" tone="primary">{{ __('crm::sharing.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
