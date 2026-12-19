{{-- ⭐ বিউটি — সদস্যপদের নবায়ন, ডেস্কের তালিকা ([[\App\Modules\Beauty\Http\Controllers\RenewalController]]): বাকি, grace-এ, থেমে গেছে.
     ⓘ ABOS তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি, টুলবার, ⋮ মেনু (লিংক পাঠানো মেনুতে), পাতা, সর্বমোট। --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Beauty\Services\MembershipRenewals;

    $mayAsk = in_array($tab, [MembershipRenewals::DUE, MembershipRenewals::GRACE], true);
    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($r, $i) => $rows->firstItem() + $i],
        ['key' => 'customer', 'label' => __('beauty::renewal.customer'), 'width' => '14rem',
            'render' => fn ($r) => $r['customer_key'] !== null
                ? new \Illuminate\Support\HtmlString('<a href="'.e(route('beauty.customer.show', $r['customer_key'])).'" class="text-(--color-link) hover:underline">'.e($r['customer']).'</a>')
                : $r['customer']],
        ['key' => 'phone', 'label' => __('beauty::renewal.phone'), 'width' => '9rem'],
        ['key' => 'plan', 'label' => __('beauty::renewal.plan'), 'width' => '12rem'],
        ['key' => 'ends_on', 'label' => __('beauty::renewal.ends_on'), 'width' => '8rem', 'render' => fn ($r) => $r['ends_on']->format('d/m/Y')],
        ['key' => 'price', 'label' => __('beauty::renewal.price'), 'numeric' => true, 'width' => '9rem', 'total' => 'money',
            'raw' => fn ($r) => (string) $r['price'], 'render' => fn ($r) => Money::format((string) $r['price'])],
        ['key' => 'asked', 'label' => __('beauty::renewal.asked_col'), 'width' => '12rem', 'wrap' => true,
            'render' => fn ($r) => $r['problem'] !== null
                ? new \Illuminate\Support\HtmlString('<span class="text-(--color-danger)" data-renewal-problem>'.e($r['problem']).'</span>')
                : ($r['asked_at'] !== null ? $r['asked_at']->format('d/m/Y').' · '.__($r['link_open'] ? 'beauty::renewal.link_open' : 'beauty::renewal.link_closed') : '—')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::renewal.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::renewal.title')" :subtitle="__('beauty::renewal.hint', ['days' => $daysBefore, 'grace' => $grace])" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-renewal-status>{{ session('status') }}</p> @endif
    <x-ui.errors />
    @if (! $auto) <p class="mb-3 text-sm text-(--color-ink-muted)" data-renewal-auto-off>{{ __('beauty::renewal.auto_off') }}</p> @endif

    <nav class="print-hide mb-3 flex flex-wrap gap-2" aria-label="{{ __('beauty::renewal.title') }}">
        @foreach (\App\Modules\Beauty\Http\Controllers\RenewalController::TABS as $t)
            <x-ui.button :href="route('beauty.renewal.index', ['tab' => $t])" :tone="$t === $tab ? 'primary' : 'secondary'">{{ __('beauty::renewal.tab.'.$t) }}</x-ui.button>
        @endforeach
    </nav>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::renewal.title')">
    <div data-boxed data-renewal-list="{{ $tab }}" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <x-ui.toolbar :title="__('beauty::renewal.tab.'.$tab)"
                :count="trans_choice('beauty::list.crm.rows', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::list.crm.search')"
                :sort="$sortOptions"
                :facets="$filters"
                view />
        </form>

        <x-ui.table
            :row-menu="fn ($r) => view('beauty::renewal.partials.row-menu', ['r' => $r, 'mayAsk' => $mayAsk])"
            :row-attributes="fn ($r) => ['data-renewal-row' => $r['public_id']]"
            :grand="$grand"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::renewal.none')"
            :rows="$rows"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :grand="$grand" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
