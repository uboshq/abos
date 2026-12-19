{{-- ⭐ এক দলের গ্রাহক — কোহর্টের সারি থেকে ([[CohortController::month()]], ba3, 20 Dec 2026); প্রতিটা গ্রাহক নিজের পাতায় খোলে --}}
@php
    $columns = [
        ['key' => 'customer', 'label' => __('crm::outlet.customer'),
         'render' => fn ($c) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('customer.show', $c)).'">'.e($c->nameWithPoint()).'</a>')],
        ['key' => 'back', 'label' => __('crm::cohort.came_back'), 'width' => '9rem',
         'render' => fn ($c) => view('crm::partials.badge', ['tone' => ($members[$c->id] ?? false) ? 'success' : 'draft', 'text' => ($members[$c->id] ?? false) ? __('crm::cohort.yes') : __('crm::cohort.no')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::cohort.members', ['month' => $month]) }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::cohort.members', ['month' => $month])" :subtitle="__('crm::cohort.title_note')" />
    </x-slot:header>

    <p class="mb-4 text-sm"><a class="text-(--color-link) underline" href="{{ route('crm.cohort.index', ['months' => $span]) }}">{{ __('crm::cohort.back') }}</a></p>

    <div class="mb-4">
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :title="__('crm::cohort.members', ['month' => $month])" :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($c) => ['data-cohort-member' => $c->public_id]"
                    :view-url="fn ($c) => route('customer.show', $c)" :empty="__('crm::cohort.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" />
    </div>
</x-layouts.app>
