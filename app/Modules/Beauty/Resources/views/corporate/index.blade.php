{{-- ⭐ কর্পোরেট বাকি (পরিকল্পনার সারি ৫৭) — প্রতিষ্ঠানের খাতাগুলো আর নতুন খাতা খোলা ([[\App\Modules\Beauty\Http\Controllers\CorporateController]]).
     ⓘ ABOS তালিকার ছাঁচ (মালিক, CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি, টুলবার, ⋮ মেনু, পাতা, সর্বমোট। --}}
@php
    use App\Core\Support\Money;

    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($r, $i) => $rows->firstItem() + $i],
        ['key' => 'company', 'label' => __('beauty::corporate.company'), 'width' => '18rem',
            'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a href="'.e(route('beauty.corporate.show', $r['public_id'])).'" class="text-(--color-link) hover:underline">'.e($r['company']).'</a>')],
        ['key' => 'members', 'label' => __('beauty::corporate.members'), 'numeric' => true, 'width' => '7rem', 'total' => 'quantity', 'raw' => fn ($r) => $r['members']],
        ['key' => 'limit', 'label' => __('beauty::corporate.limit'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($r) => $r['limit'] !== null ? Money::format((string) $r['limit']) : '—'],
        ['key' => 'month', 'label' => __('beauty::corporate.this_month'), 'numeric' => true, 'width' => '10rem', 'total' => 'money',
            'raw' => fn ($r) => (string) $r['month'], 'render' => fn ($r) => Money::format((string) $r['month'])],
        ['key' => 'state', 'label' => __('beauty::corporate.state'), 'width' => '6rem',
            'render' => fn ($r) => view('beauty::plans.partials.state', ['on' => (bool) $r['active']])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::corporate.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::corporate.title')" :subtitle="__('beauty::corporate.hint')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-corporate-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <details id="corporate-open" class="print-hide mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" @if ($errors->any()) open @endif>
        <summary class="cursor-pointer text-sm font-semibold">{{ __('beauty::corporate.open') }}</summary>
        <form method="POST" action="{{ route('beauty.corporate.store') }}" class="mt-3 flex flex-wrap items-end gap-2" data-corporate-open>
            @csrf
            <x-ui.field name="customer" id="corporate-customer" :label="__('beauty::corporate.customer')" />
            <x-ui.field name="member_monthly_limit" id="corporate-limit" inputmode="decimal" :label="__('beauty::corporate.limit')" />
            <x-ui.button type="submit" tone="primary">{{ __('beauty::corporate.open') }}</x-ui.button>
        </form>
    </details>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::corporate.title')">
    <div data-boxed data-corporate-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::corporate.title')"
                :count="trans_choice('beauty::list.crm.rows', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::list.crm.search')"
                :sort="$sortOptions"
                :facets="$filters"
                view>
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" href="#corporate-open">{{ __('beauty::corporate.open') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :row-menu="fn ($r) => view('beauty::corporate.partials.row-menu', ['r' => $r])"
            :row-attributes="fn ($r) => ['data-corporate-row' => $r['public_id']]"
            :grand="$grand"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::corporate.none')"
            :rows="$rows"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :grand="$grand" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
