{{--
    ⭐ প্যাকেজের তালিকা — ABOS তালিকার ছাঁচ (মালিক, CO ২০ ডিসেম্বর ২০২৬: "ফিল্টারের বারটাও দেও নাই … এক্ষুনি ঠিক করো"):
    ডানে ছাঁকনি ([[filter-layout]]), টুলবারে খোঁজা/সাজানো/কলাম/রূপ, তালিকা, ⋮ মেনু, পাতা আর যোগফল।
    ⓘ নিয়ন্ত্রক [[\App\Modules\Beauty\Http\Controllers\Plans\PackagePlanController::index()]]।
--}}
@php
    use App\Core\Support\Money;
    use App\Modules\Beauty\Prepaid\PlanBuilder;

    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($p, $i) => $plans->firstItem() + $i],
        ['key' => 'name', 'label' => __('beauty::plan.col.name'), 'width' => '16rem',
            'render' => fn ($p) => new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('beauty.package_plan.show', $p)).'">'.e($p->name_en).'</a>'
                .($p->name_bn ? '<span class="block text-xs text-(--color-ink-muted)">'.e($p->name_bn).'</span>' : ''))],
        ['key' => 'rows', 'label' => __('beauty::plan.col.rows'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($p) => count((array) ($p->items ?: $p->lines))],
        ['key' => 'sessions', 'label' => __('beauty::plan.col.sessions'), 'numeric' => true, 'width' => '7rem', 'total' => 'quantity',
            'raw' => fn ($p) => array_sum(array_map('intval', (array) $p->lines)), 'render' => fn ($p) => array_sum(array_map('intval', (array) $p->lines))],
        ['key' => 'value', 'label' => __('beauty::plan.col.value'), 'numeric' => true, 'width' => '9rem',
            'render' => fn ($p) => bccomp($values[$p->id] ?? '0', '0', 4) > 0 ? Money::format($values[$p->id]) : '—'],
        ['key' => 'price', 'label' => __('beauty::plan.col.price'), 'numeric' => true, 'width' => '9rem', 'total' => 'money',
            'raw' => fn ($p) => bcadd((string) $p->price, '0', 4), 'render' => fn ($p) => Money::format((string) $p->price)],
        ['key' => 'saving', 'label' => __('beauty::plan.col.saving'), 'numeric' => true, 'width' => '6rem',
            // ⓘ ঋণাত্মক সাশ্রয় = দাম মোট মূল্যমানের বেশি — লাল দাগ আর সতর্কতা (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬: "Bridal glow −৫.২%")
            'render' => fn ($p) => bccomp($values[$p->id] ?? '0', '0', 4) > 0
                ? view('beauty::plans.partials.saving', ['saving' => PlanBuilder::savingPercent($values[$p->id], bcadd((string) $p->price, '0', 4))])
                : '—'],
        ['key' => 'validity', 'label' => __('beauty::plan.col.validity'), 'width' => '7rem',
            'render' => fn ($p) => $p->validity_days ? __('beauty::plan.days', ['days' => $p->validity_days]) : __('beauty::plan.no_limit')],
        ['key' => 'branches', 'label' => __('beauty::plan.col.branches'), 'width' => '10rem',
            'render' => fn ($p) => empty($p->branches) ? __('beauty::plan.all_branches') : __('beauty::plan.branch_count', ['count' => count($p->branches)])],
        ['key' => 'online', 'label' => __('beauty::plan.col.online'), 'width' => '6rem', 'render' => fn ($p) => $p->sell_online ? __('beauty::plan.yes') : __('beauty::plan.no')],
        ['key' => 'sold', 'label' => __('beauty::plan.col.sold'), 'numeric' => true, 'width' => '6rem', 'total' => 'quantity',
            'raw' => fn ($p) => (int) $p->sold_count, 'render' => fn ($p) => (int) $p->sold_count],
        ['key' => 'state', 'label' => __('beauty::plan.col.state'), 'width' => '6rem',
            'render' => fn ($p) => view('beauty::plans.partials.state', ['on' => (bool) $p->is_active])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::plan.packages') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::plan.packages')">
    <div data-boxed data-package-plans class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::plan.packages')"
                :count="trans_choice('beauty::plan.package_count', $plans->total(), ['count' => $plans->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::plan.search_package')"
                :sort="$sortOptions"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('beauty.package.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('beauty.package_plan.create')">{{ __('beauty::plan.new_package') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :row-menu="fn ($p) => view('beauty::plans.partials.row-menu', ['plan' => $p, 'kind' => 'package'])"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::plan.no_packages')"
            :rows="$plans"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :grand="$grand ?? []"
            :columns="$columns" />

        <x-ui.pager :rows="$plans" />
        <x-ui.list-totals :rows="$plans" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
