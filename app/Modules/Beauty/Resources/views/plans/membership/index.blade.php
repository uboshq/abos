{{--
    ⭐ সদস্যপদের তালিকা — ABOS তালিকার ছাঁচ (মালিক, CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি, টুলবার, তালিকা, ⋮ মেনু, পাতা, যোগফল।
    ⓘ নিয়ন্ত্রক [[\App\Modules\Beauty\Http\Controllers\Plans\MembershipPlanController::index()]]।
--}}
@php
    use App\Core\Support\Money;

    $pct = fn ($p, string $key) => ($v = ((array) ($p->benefits ?? []))[$key] ?? null) !== null ? rtrim(rtrim((string) $v, '0'), '.').'%' : '—';
    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($p, $i) => $plans->firstItem() + $i],
        ['key' => 'name', 'label' => __('beauty::plan.col.name'), 'width' => '16rem',
            'render' => fn ($p) => new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('beauty.membership_plan.show', $p)).'">'.e($p->name_en).'</a>'
                .($p->name_bn ? '<span class="block text-xs text-(--color-ink-muted)">'.e($p->name_bn).'</span>' : ''))],
        ['key' => 'period', 'label' => __('beauty::plan.col.period'), 'width' => '7rem', 'render' => fn ($p) => $periods[$p->period] ?? $p->period],
        ['key' => 'fee', 'label' => __('beauty::plan.col.fee'), 'numeric' => true, 'width' => '9rem', 'total' => 'money',
            'raw' => fn ($p) => bcadd((string) $p->price, '0', 4), 'render' => fn ($p) => Money::format((string) $p->price)],
        ['key' => 'joining_fee', 'label' => __('beauty::plan.col.joining_fee'), 'numeric' => true, 'width' => '8rem',
            'render' => fn ($p) => bccomp((string) ($p->joining_fee ?? '0'), '0', 4) > 0 ? Money::format((string) $p->joining_fee) : '—'],
        ['key' => 'free', 'label' => __('beauty::plan.col.free'), 'numeric' => true, 'width' => '7rem',
            'render' => fn ($p) => array_sum(array_map('intval', (array) (((array) ($p->benefits ?? []))['free'] ?? []))) ?: '—'],
        ['key' => 'service_off', 'label' => __('beauty::plan.col.service_off'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($p) => $pct($p, 'discount_percent')],
        ['key' => 'product_off', 'label' => __('beauty::plan.col.product_off'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($p) => $pct($p, 'product_discount_percent')],
        ['key' => 'auto_renew', 'label' => __('beauty::plan.col.auto_renew'), 'width' => '6rem', 'render' => fn ($p) => $p->auto_renew ? __('beauty::plan.yes') : __('beauty::plan.no')],
        ['key' => 'branches', 'label' => __('beauty::plan.col.branches'), 'width' => '9rem',
            'render' => fn ($p) => empty($p->branches) ? __('beauty::plan.all_branches') : __('beauty::plan.branch_count', ['count' => count($p->branches)])],
        ['key' => 'online', 'label' => __('beauty::plan.col.online'), 'width' => '6rem', 'render' => fn ($p) => $p->sell_online ? __('beauty::plan.yes') : __('beauty::plan.no')],
        ['key' => 'members', 'label' => __('beauty::plan.col.members'), 'numeric' => true, 'width' => '7rem', 'total' => 'quantity',
            'raw' => fn ($p) => (int) $p->members_count, 'render' => fn ($p) => (int) $p->members_count],
        ['key' => 'state', 'label' => __('beauty::plan.col.state'), 'width' => '6rem',
            'render' => fn ($p) => view('beauty::plans.partials.state', ['on' => (bool) $p->is_active])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::plan.memberships') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::plan.memberships')">
    <div data-boxed data-membership-plans class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::plan.memberships')"
                :count="trans_choice('beauty::plan.membership_count', $plans->total(), ['count' => $plans->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::plan.search_membership')"
                :sort="$sortOptions"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('beauty.membership.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('beauty.membership_plan.create')">{{ __('beauty::plan.new_membership') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :row-menu="fn ($p) => view('beauty::plans.partials.row-menu', ['plan' => $p, 'kind' => 'membership'])"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::plan.no_memberships')"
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
