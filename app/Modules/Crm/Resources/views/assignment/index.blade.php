{{-- ⭐ লিড বণ্টনের নিয়ম — তালিকা আর নতুন নিয়ম ([[AssignmentController]], [[LeadAssignment]]) --}}
@php
    $columns = [
        ['key' => 'sort_order', 'label' => __('crm::assignment.sort_order'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => (string) $r->sort_order],
        ['key' => 'name', 'label' => __('crm::assignment.name'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('crm.assignment.edit', $r->public_id)).'">'.e($r->name).'</a>')],
        ['key' => 'method', 'label' => __('crm::assignment.method'), 'render' => fn ($r) => $methods[$r->method] ?? $r->method],
        ['key' => 'source', 'label' => __('crm::assignment.source'), 'render' => fn ($r) => $r->source ? ($sources[$r->source] ?? $r->source) : __('crm::assignment.any_source')],
        ['key' => 'members', 'label' => __('crm::assignment.members'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r->members_count],
        ['key' => 'state', 'label' => __('crm::assignment.state'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->is_active ? 'success' : 'draft', 'text' => $r->is_active ? __('crm::assignment.on') : __('crm::assignment.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::assignment.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::assignment.title')" :subtitle="__('crm::assignment.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-assignment-totals class="mb-4 text-sm">{{ __('crm::assignment.totals', $totals) }}</p>

    <div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (কলাম), ⋮ থেকে খোলা আর চালু/বন্ধ, পাতা, সর্বমোট (ba3) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :title="__('crm::assignment.title')" :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$rules" :columns="$columns" :row-attributes="fn ($r) => ['data-assignment-rule' => $r->public_id]"
                    :row-menu="fn ($r) => view('crm::assignment.row-menu', ['r' => $r])" :empty="__('crm::assignment.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rules" /></div>
    <x-ui.list-totals :rows="$rules" :columns="$columns" />
    </div>

    <form method="POST" action="{{ route('crm.assignment.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::assignment.new_rule') }}</h2>
        @include('crm::assignment._rule-fields', ['rule' => null])
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('crm::assignment.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
