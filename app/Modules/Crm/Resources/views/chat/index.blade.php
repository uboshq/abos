{{-- ওয়েবসাইটের চ্যাট-উইজেট — তালিকা, পাতা ভাগ, মোট ([[ChatWidgetController]]); বার্তা পড়া হয় ইনবক্সে --}}
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::chat.name'),
         'render' => fn ($w) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('crm.chat.show', $w->id)).'">'.e($w->name).'</a>')],
        ['key' => 'branch', 'label' => __('crm::chat.branch'), 'width' => '12rem', 'render' => fn ($w) => $w->branch?->name() ?? '—'],
        ['key' => 'origins', 'label' => __('crm::chat.origins'), 'wrap' => true, 'render' => fn ($w) => implode(', ', $w->originList())],
        ['key' => 'state', 'label' => __('crm::chat.state'), 'width' => '7rem',
         'render' => fn ($w) => view('crm::partials.badge', ['tone' => $w->is_active ? 'success' : 'draft', 'text' => $w->is_active ? __('crm::chat.on') : __('crm::chat.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::chat.widgets') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::chat.widgets')" :subtitle="__('crm::chat.widgets_note')" />
    </x-slot:header>

    <section data-boxed data-chat-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::chat.total') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['all'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::chat.active') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['active'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::chat.chats') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['chats'] }}</p>
        </div>
    </section>

    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'name_az'])" :title="__('crm::chat.widgets')"
                          :columns="$columns" :search-placeholder="__('crm::chat.name')" :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('crm.inbox.index')">{{ __('crm::chat.open_inbox') }}</x-ui.button>
                    <x-ui.button tone="primary" icon="plus" :href="route('crm.chat.create')">{{ __('crm::chat.new') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :rows="$widgets" :columns="$columns" :view-url="fn ($w) => route('crm.chat.show', $w->id)" :empty="__('crm::chat.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$widgets" /></div>
    <x-ui.list-totals :rows="$widgets" :columns="$columns" />
</x-layouts.app>
