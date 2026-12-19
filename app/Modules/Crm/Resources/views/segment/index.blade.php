{{--
    গ্রাহকের ভাগ — নিয়মে বা হাতে বাছা; কতজন গোনা দেখার শাখায় ([[SegmentController::index()]])।
--}}
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::segment.name'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.segment.edit', $r->id)) . '">' . e($r->name) . '</a>')],
        ['key' => 'kind', 'label' => __('crm::segment.kind'), 'width' => '9rem',
         'render' => fn ($r) => __('crm::segment.kinds.' . $r->kind)],
        ['key' => 'count', 'label' => __('crm::segment.count'), 'width' => '10rem',
         'render' => fn ($r) => (string) ($counts[(int) $r->id] ?? 0)],
        ['key' => 'retired', 'label' => __('crm::segment.retired'), 'width' => '6rem',
         'render' => fn ($r) => $r->retired_at ? '✓' : '-'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::segment.segments') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::segment.segments')" :subtitle="__('crm::segment.segments_note')" />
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
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :title="__('crm::segment.segments')"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::segment.segments_note') : null"
                          :columns="$columns"
                          :share="false" :print="false">
                <x-slot:actions>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="retired" value="1" @checked(request()->boolean('retired'))>
                        {{ __('crm::segment.show_retired') }}
                    </label>
                    <x-ui.button type="submit" tone="secondary">{{ __('core.action.apply') }}</x-ui.button>
                    @can('crm.campaign.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('crm.segment.create')">
                            {{ __('crm::segment.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.segment.edit', $r->id)" :rows="$segments" :columns="$columns"
                    :empty="__('crm::segment.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$segments" /></div>
    <x-ui.list-totals :rows="$segments" :columns="$columns" />
</x-layouts.app>
