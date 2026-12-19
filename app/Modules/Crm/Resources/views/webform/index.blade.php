{{--
    ওয়েব-ফর্মের তালিকা — দেখার শাখার; কতটা জমা ([[WebFormController::index()]])।
--}}
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::webform.name'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.webform.show', $r->id)) . '">' . e($r->name) . '</a>')],
        ['key' => 'entries', 'label' => __('crm::webform.entries'), 'width' => '7rem',
         'render' => fn ($r) => (string) ($entries[$r->id] ?? 0)],
        ['key' => 'active', 'label' => __('crm::webform.active'), 'width' => '6rem',
         'render' => fn ($r) => $r->is_active ? '✓' : __('crm::webform.closed')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::webform.forms') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::webform.forms')" :subtitle="__('crm::webform.forms_note')" />
    </x-slot:header>
    @endunless

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'newest'])" :title="__('crm::webform.forms')"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::webform.forms_note') : null"
                          :columns="$columns" :search="false"
                          :share="false" :print="false">
                <x-slot:actions>
                    @can('crm.campaign.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('crm.webform.create')">
                            {{ __('crm::webform.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.webform.show', $r->id)" :rows="$forms" :columns="$columns"
                    :empty="__('crm::webform.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$forms" /></div>
    <x-ui.list-totals :rows="$forms" :columns="$columns" />
</x-layouts.app>
