{{--
    ইনবক্সের তালিকা — না বাছলে খোলা আর অপেক্ষায়, শেষ কথা আগে। দেখার দেয়াল মডেলের কোয়েরিতে ([[Conversation]]);
    শাখা বাছা থাকলে সেই শাখার।
--}}
@php
    $columns = [
        ['key' => 'contact', 'label' => __('crm::inbox.contact'), 'width' => '14rem',
         'render' => fn ($c) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.inbox.show', $c->id)) . '">'
             . e($customers[$c->customer_id] ?? ($c->contact_name ?: $c->address)) . '</a>')],
        ['key' => 'channel', 'label' => __('crm::inbox.channel_label'), 'width' => '7rem',
         'render' => fn ($c) => __('crm::inbox.channel.' . $c->channel)],
        ['key' => 'last', 'label' => __('crm::inbox.last'),
         'render' => fn ($c) => \Illuminate\Support\Str::limit((string) $c->last_text, 90)],
        ['key' => 'unread', 'label' => __('crm::inbox.unread'), 'width' => '6rem',
         'render' => fn ($c) => (int) $c->unread > 0 ? (string) $c->unread : ''],
        ['key' => 'owner', 'label' => __('crm::inbox.owner'), 'width' => '9rem',
         'render' => fn ($c) => $people[$c->owner_user_id] ?? '-'],
        ['key' => 'when', 'label' => __('crm::inbox.when'), 'width' => '9rem',
         'render' => fn ($c) => $c->last_message_at?->format('d M, H:i')
             . ($c->waiting_since !== null ? ' · ' . __('crm::inbox.waiting') : '')],
        ['key' => 'status', 'label' => __('crm::inbox.status_label'), 'width' => '7rem',
         'render' => fn ($c) => __('crm::inbox.status.' . $c->status)],
    ];

    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('status', __('crm::inbox.status_label'),
            collect(\App\Modules\Crm\Services\Inbox::STATUSES)
                ->mapWithKeys(fn ($s) => [$s => __('crm::inbox.status.' . $s)])->all(),
            __('crm::inbox.all_statuses')),
        \App\Core\ListFilter\Facets::pick('channel', __('crm::inbox.channel_label'),
            collect(\App\Modules\Crm\Services\Inbox::CHANNELS)
                ->mapWithKeys(fn ($c) => [$c => __('crm::inbox.channel.' . $c)])->all(),
            __('crm::inbox.all_channels')),
        \App\Core\ListFilter\Facets::pick('who', __('crm::inbox.who_label'),
            ['mine' => __('crm::inbox.who.mine'), 'nobody' => __('crm::inbox.who.nobody'), 'unread' => __('crm::inbox.who.unread')],
            __('crm::inbox.everyone')),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::inbox.inbox') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::inbox.inbox')" :subtitle="__('crm::inbox.inbox_note')" />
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
            <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'waiting_long', 'oldest'])" :title="__('crm::inbox.inbox')"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::inbox.inbox_note') : null"
                          :columns="$columns"
                          :search-placeholder="__('crm::inbox.search')"
                          :export="false" :share="false" :print="false" :facets="$facetPanel">
                <x-slot:actions>
                    @can('crm.inbox.manage')
                        <x-ui.button tone="secondary" icon="messaging" :href="route('crm.canned.index')">
                            {{ __('crm::inbox.canned_replies') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.inbox.show', $r->id)" :rows="$conversations" :columns="$columns"
                    :empty="$q ? __('core.empty.no_results') : __('crm::inbox.no_conversations')" />

        <x-ui.pager :rows="$conversations" />
        <x-ui.list-totals :rows="$conversations" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
