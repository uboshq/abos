{{--
    তৈরি উত্তরের তালিকা — সবার আর নিজের; অন্যের নিজেরটা আসে না ([[CannedReplyController]])।
--}}
@php
    $columns = [
        ['key' => 'shortcut', 'label' => __('crm::inbox.shortcut'), 'width' => '9rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.canned.edit', $r->id)) . '">/' . e($r->shortcut) . '</a>')],
        ['key' => 'title', 'label' => __('crm::inbox.title'), 'width' => '12rem',
         'render' => fn ($r) => $r->title],
        ['key' => 'body', 'label' => __('crm::inbox.body'),
         'render' => fn ($r) => \Illuminate\Support\Str::limit((string) $r->body, 90)],
        ['key' => 'whose', 'label' => __('crm::inbox.who_label'), 'width' => '6rem',
         'render' => fn ($r) => $r->owner_user_id === null ? __('crm::inbox.everyone_badge') : __('crm::inbox.mine_badge')],
        ['key' => 'uses', 'label' => __('crm::inbox.uses'), 'width' => '5rem',
         'render' => fn ($r) => (string) $r->uses],
        ['key' => 'active', 'label' => __('crm::inbox.active'), 'width' => '5rem',
         'render' => fn ($r) => $r->is_active ? '✓' : '-'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::inbox.canned_replies') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::inbox.canned_replies')" :subtitle="__('crm::inbox.canned_note')" />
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

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('crm::inbox.canned_replies')" :facets="$filters"
                          :sort="\App\Core\ListFilter\ListSort::labels(['code', 'name_az', 'newest'])"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::inbox.canned_note') : null"
                          :columns="$columns"
                          :search-placeholder="__('crm::inbox.search')"
                          :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('crm.canned.create')">
                        {{ __('crm::inbox.new_canned') }}
                    </x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.canned.edit', $r->id)" :rows="$replies" :columns="$columns"
                    :empty="$q ? __('core.empty.no_results') : __('crm::inbox.no_canned')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$replies" /></div>
    <x-ui.list-totals :rows="$replies" :columns="$columns" />
</x-layouts.app>
