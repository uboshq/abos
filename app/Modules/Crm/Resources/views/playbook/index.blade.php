{{-- প্লেবুক — তালিকা, পাতা ভাগ, মোট; কোন ধাপের, কয়টা প্রশ্ন, কয়টা ডিলে উত্তর ([[PlaybookController]]) --}}
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::playbook.name'), 'render' => fn ($b) => $b->name],
        ['key' => 'stage', 'label' => __('crm::playbook.stage'), 'width' => '11rem', 'render' => fn ($b) => $b->stage_id ? ($stages[$b->stage_id] ?? '—') : __('crm::playbook.every_stage')],
        ['key' => 'questions', 'label' => __('crm::playbook.questions'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($b) => (string) $b->questions_count],
        ['key' => 'deals', 'label' => __('crm::playbook.deals'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($b) => (string) (int) ($answeredDeals[$b->id] ?? 0)],
        ['key' => 'state', 'label' => __('crm::playbook.state'), 'width' => '7rem',
         'render' => fn ($b) => view('crm::partials.badge', ['tone' => $b->is_active ? 'success' : 'draft', 'text' => $b->is_active ? __('crm::playbook.on') : __('crm::playbook.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::playbook.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::playbook.title')" :subtitle="__('crm::playbook.title_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <section data-boxed class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::playbook.total') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['all'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::playbook.active') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['active'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::playbook.deals') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['deals'] }}</p>
        </div>
    </section>


    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'name_az'])" :title="__('crm::playbook.title')"
                          :columns="$columns" :search-placeholder="__('crm::playbook.name')" :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('crm.playbook.create')">{{ __('crm::playbook.new') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :rows="$books" :columns="$columns" :row-menu="fn ($b) => view('crm::playbook.row-menu', ['b' => $b])" :empty="__('crm::playbook.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$books" /></div>
    <x-ui.list-totals :rows="$books" :columns="$columns" />
</x-layouts.app>
