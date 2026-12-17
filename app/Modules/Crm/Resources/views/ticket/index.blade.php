{{--
    অভিযোগের তালিকা — না বাছলে কেবল খোলাগুলো, শেষ সময় ধরে সাজানো যায়।
    দেখার দেয়াল মডেলের কোয়েরিতে ([[Ticket]]); শাখা বাছা থাকলে সেই শাখার।
--}}
@php
    $columns = [
        ['key' => 'ticket_no', 'label' => __('crm::desk.ticket_no'), 'width' => '9rem',
         'render' => fn ($t) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.ticket.show', $t->id)) . '">' . e($t->ticket_no) . '</a>')],
        ['key' => 'subject', 'label' => __('crm::desk.subject'),
         'render' => fn ($t) => $t->subject],
        ['key' => 'customer', 'label' => __('crm::desk.customer'), 'width' => '12rem',
         'render' => fn ($t) => $customers[$t->customer_id] ?? ($t->contact_name ?: ($t->contact_mobile ?: '-'))],
        ['key' => 'priority', 'label' => __('crm::desk.priority_label'), 'width' => '7rem',
         'render' => fn ($t) => __('crm::desk.priority.' . $t->priority)],
        ['key' => 'assignee', 'label' => __('crm::desk.assignee'), 'width' => '9rem',
         'render' => fn ($t) => $people[$t->assignee_user_id] ?? '-'],
        ['key' => 'resolve_due', 'label' => __('crm::desk.resolve_due'), 'width' => '10rem',
         'render' => fn ($t) => $t->resolve_due?->format('d M, H:i')
             . ($t->isOpen() && $t->resolve_due?->isPast() ? ' · ' . __('crm::desk.late') : '')],
        ['key' => 'status', 'label' => __('crm::desk.status_label'), 'width' => '8rem',
         'render' => fn ($t) => view('crm::ticket.partials.status', ['ticket' => $t])],
    ];

    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('status', __('crm::desk.status_label'),
            collect(\App\Modules\Crm\Services\TicketDesk::STATUSES)
                ->mapWithKeys(fn ($s) => [$s => __('crm::desk.status.' . $s)])->all(),
            __('crm::desk.all_statuses')),
        \App\Core\ListFilter\Facets::pick('priority', __('crm::desk.priority_label'),
            collect(\App\Modules\Crm\Services\TicketDesk::PRIORITIES)
                ->mapWithKeys(fn ($p) => [$p => __('crm::desk.priority.' . $p)])->all(),
            __('crm::desk.all_priorities')),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::desk.tickets') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::desk.tickets')" :subtitle="__('crm::desk.tickets_note')" />
    </x-slot:header>
    @endunless

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['due_soon', 'newest', 'oldest'])" :title="__('crm::desk.tickets')"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::desk.tickets_note') : null"
                          :columns="$columns"
                          :search-placeholder="__('crm::desk.search')"
                          :export="false" :share="false" :print="false" :facets="$facetPanel">
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('crm.ticket.create')">
                        {{ __('crm::desk.new_ticket') }}
                    </x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.ticket.show', $r->id)" :rows="$tickets" :columns="$columns"
                    :empty="$q ? __('core.empty.no_results') : __('crm::desk.no_tickets')" />

        <x-ui.pager :rows="$tickets" />
        <x-ui.list-totals :rows="$tickets" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
