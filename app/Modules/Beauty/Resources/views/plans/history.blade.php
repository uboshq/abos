{{--
    ⭐ প্যাকেজ/সদস্যপদের বদলের ইতিহাস — কে, কখন, কোন ঘর আগে কী ছিল পরে কী ([[AuditTrail]]).
    ⓘ ইতিহাসও তালিকা — ABOS ছাঁচে (CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি (কী হয়েছে), খোঁজা (ঘরের নাম), সাজানো, ⋮ মেনু, পাতা, যোগফল।
--}}
@php
    $route = $kind === 'package' ? 'beauty.package_plan.' : 'beauty.membership_plan.';
    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($t, $i) => $trail->firstItem() + $i],
        ['key' => 'when', 'label' => __('beauty::plan.history_when'), 'width' => '11rem', 'render' => fn ($t) => $t->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i')],
        ['key' => 'who', 'label' => __('beauty::plan.history_who'), 'width' => '10rem', 'render' => fn ($t) => $t->user?->name ?? '—'],
        ['key' => 'action', 'label' => __('beauty::plan.history_action'), 'width' => '7rem', 'render' => fn ($t) => __('beauty::plan.actions.'.$t->action) === 'beauty::plan.actions.'.$t->action ? $t->action : __('beauty::plan.actions.'.$t->action)],
        ['key' => 'what', 'label' => __('beauty::plan.history_field'), 'wrap' => true,
            'render' => fn ($t) => view('beauty::plans.partials.changes', ['changes' => $t->changes, 'event' => $t->action, 'trail' => $t])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::plan.history_field')">
    <div data-boxed data-plan-history class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="$title"
                :count="trans_choice('beauty::plan.history_count', $trail->total(), ['count' => $trail->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::plan.history_search')"
                :sort="$sortOptions"
                :facets="$filters">
                <x-slot:actions>
                    <x-ui.button icon="undo" :href="$back">{{ __('beauty::plan.back') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :row-menu="fn ($t) => view('beauty::plans.partials.history-menu', ['t' => $t, 'record' => $record, 'route' => $route])"
            :rows="$trail"
            :columns="$columns"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::plan.history_none')" />
        <x-ui.pager :rows="$trail" />
        <x-ui.list-totals :rows="$trail" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
