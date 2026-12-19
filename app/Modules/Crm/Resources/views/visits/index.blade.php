{{-- ⭐ CRM তৃতীয় ফাঁক ১৮ — সম্মতি দেওয়া দর্শকেরা ([[VisitController]]) --}}
@php
    $columns = [
        ['key' => 'visitor', 'label' => __('crm::visits.visitor'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('crm.visits.show', $r->id)).'">'.e(__('crm::visits.visitor_no', ['no' => $r->id])).'</a>')],
        ['key' => 'site', 'label' => __('crm::visits.site'), 'width' => '12rem', 'render' => fn ($r) => $r->widget?->name],
        ['key' => 'views', 'label' => __('crm::visits.views'), 'numeric' => true, 'width' => '6rem', 'total' => 'quantity', 'raw' => fn ($r) => (string) $r->views, 'render' => fn ($r) => (string) $r->views],
        ['key' => 'last_seen', 'label' => __('crm::visits.last_seen'), 'width' => '10rem', 'render' => fn ($r) => $r->last_seen_at?->format('d M Y H:i')],
        ['key' => 'chat', 'label' => __('crm::visits.chat'), 'width' => '9rem',
         'render' => fn ($r) => $r->conversation_id ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('crm.inbox.show', $r->conversation_id)).'">'.e(__('crm::visits.open_chat')).'</a>') : '-'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::visits.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::visits.title')" :subtitle="__('crm::visits.title_note', ['days' => \App\Modules\Crm\Services\SiteTracker::KEEP_DAYS])" />
    </x-slot:header>

    <section data-boxed data-visits-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::visits.visitors') }}</p><p class="font-semibold tabular-nums">{{ $totals['visitors'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::visits.chatted') }}</p><p class="font-semibold tabular-nums">{{ $totals['chatted'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::visits.views_30') }}</p><p class="font-semibold tabular-nums">{{ $totals['views_30'] }}</p></div>
    </section>

{{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :title="__('crm::visits.title')"
                          :columns="$columns" :search-placeholder="__('crm::visits.visitor')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-visitor' => $r->public_id]" :view-url="fn ($r) => route('crm.visits.show', $r->id)" :empty="__('crm::visits.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
