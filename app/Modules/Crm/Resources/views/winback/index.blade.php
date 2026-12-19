{{-- ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানো ([[WinBackController]], [[WinBack]]) --}}
@php
    $columns = [
        ['key' => 'branch', 'label' => __('crm::winback.branch'), 'render' => fn ($r) => $branchNames[$r->branch_id] ?? '—'],
        ['key' => 'reason', 'label' => __('crm::winback.reason'), 'render' => fn ($r) => $r->reason ?? __('crm::winback.any_reason')],
        ['key' => 'days', 'label' => __('crm::winback.days'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r->days],
        ['key' => 'state', 'label' => __('crm::winback.state'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->is_active ? 'success' : 'draft', 'text' => $r->is_active ? __('crm::winback.on') : __('crm::winback.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::winback.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::winback.title')" :subtitle="__('crm::winback.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-winback-totals class="mb-4 text-sm">{{ __('crm::winback.totals', $totals) }}</p>

    <div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (সাজানো, কলাম), ⋮ থেকে চালু/বন্ধ, পাতা, সর্বমোট (ba3) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['oldest', 'newest'])" :title="__('crm::winback.title')"
                          :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$rules" :columns="$columns" :row-attributes="fn ($r) => ['data-winback-rule' => $r->public_id]"
                    :row-menu="fn ($r) => view('crm::winback.row-menu', ['r' => $r, 'branch' => $branchNames[$r->branch_id] ?? '—'])" :empty="__('crm::winback.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rules" /></div>
    <x-ui.list-totals :rows="$rules" :columns="$columns" />
    </div>

    <form method="POST" action="{{ route('crm.winback.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::winback.new_rule') }}</h2>
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::winback.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.field name="reason" :label="__('crm::winback.reason_word')" :value="old('reason')" />
        <x-ui.field name="days" type="number" min="1" max="{{ \App\Modules\Crm\Services\WinBack::MOST_DAYS }}" :label="__('crm::winback.days')" :value="old('days', 90)" required />
        <p class="text-xs text-(--color-ink-muted) sm:col-span-2 xl:col-span-3">{{ __('crm::winback.no_message') }}</p>
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('crm::winback.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
