{{--
    ⭐ ইজারার তালিকা (IFRS 16) — ভাড়ার চুক্তির তালিকার একই ছাঁদ; মাস শেষের জাবেদার বোতাম মাথায় (২ জানুয়ারি ২০২৭; [[LeaseController]])।
--}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $leaseColumns = [
        ['key' => 'who', 'label' => __('finance::field.rental_counterparty'),
         'render' => fn ($l) => new \Illuminate\Support\HtmlString('<a href="'.e(route('finance.lease.show', $l->rental_contract_id)).'" class="text-(--color-brand-500) underline-offset-2 hover:underline">'.e($l->contract?->counterparty ?? '—').'</a>')],
        ['key' => 'no', 'label' => __('finance::lease.contract'), 'width' => '8rem', 'render' => fn ($l) => $l->drillDocumentNo()],
        ['key' => 'first_liability', 'total' => 'money', 'label' => __('finance::lease.first_liability'), 'numeric' => true, 'render' => fn ($l) => $money($l->first_liability)],
        ['key' => 'liability_now', 'label' => __('finance::lease.liability_now'), 'numeric' => true, 'render' => fn ($l) => $money($l->liabilityNow())],
        ['key' => 'within_year', 'label' => __('finance::lease.within_year'), 'numeric' => true, 'render' => fn ($l) => $money($l->dueWithinAYear())],
        ['key' => 'asset_cost', 'total' => 'money', 'label' => __('finance::lease.asset_cost'), 'numeric' => true, 'render' => fn ($l) => $money($l->asset_cost)],
        ['key' => 'asset_now', 'label' => __('finance::lease.asset_now'), 'numeric' => true, 'render' => fn ($l) => $money($l->assetNow())],
        ['key' => 'ends_on', 'label' => __('finance::field.rental_ends_on'), 'width' => '8rem', 'render' => fn ($l) => \App\Core\Support\DateFormat::format($l->ended_on ?? $l->ends_on)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('finance::lease.title') }}</x-slot:title>

    <x-ui.saved />
    <x-ui.errors />

    @unless ($on)
        <p data-lease-off class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('finance::lease.off_note') }}</p>
    @endunless

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <section data-boxed data-lease-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            @if ($tab === 'closed')
                <input type="hidden" name="tab" value="closed">
            @endif

            <x-ui.toolbar :facets="$filters" :title="__('finance::lease.title')" :subtitle="__('finance::lease.list_note')"
                :sort="\App\Core\ListFilter\ListSort::labels(['due_soon', 'newest', 'oldest', 'amount_high', 'amount_low'])"
                :columns="$leaseColumns" :search-placeholder="__('finance::message.rental_search')" :quiet="['tab']" />
        </form>

        @if ($tab === 'running' && $on)
            @can('finance.rental.create')
                <form method="POST" action="{{ route('finance.lease.run') }}" data-lease-run class="flex w-full flex-wrap items-end gap-2 px-2 pb-2 text-sm">
                    @csrf
                    <label class="grid gap-0.5">
                        <span class="block text-2xs text-(--color-ink-muted)">{{ __('finance::lease.run_month') }}</span>
                        <x-ui.month name="month" required :value="now()->subMonthNoOverflow()->format('Y-m')" :max="now()->subMonthNoOverflow()->format('Y-m')"
                                    class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2 text-sm" />
                    </label>
                    <x-ui.button type="submit" tone="secondary">{{ __('finance::lease.run') }}</x-ui.button>
                    <span class="text-2xs text-(--color-ink-muted)">{{ __('finance::lease.run_note') }}</span>
                </form>
            @endcan
        @endif

        <nav class="flex flex-wrap gap-1 border-b border-(--color-border) px-2 text-sm" aria-label="{{ __('finance::lease.title') }}">
            @foreach (['running' => __('finance::state.active'), 'closed' => __('finance::state.closed')] as $key => $label)
                <a href="{{ route('finance.lease.index', $key === 'running' ? [] : ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   class="-mb-px flex min-h-(--spacing-touch) items-center gap-2 border-b-2 px-3 {{ $tab === $key ? 'border-(--color-brand-500) font-semibold text-(--color-ink)' : 'border-transparent text-(--color-ink-muted) hover:text-(--color-ink)' }}">
                    {{ $label }}
                    <span class="rounded-full bg-(--color-surface-sunken) px-2 text-2xs text-(--color-ink-muted)">{{ $counts[$key] }}</span>
                </a>
            @endforeach
        </nav>

        <x-ui.table :rows="$leases" :grand="$grand ?? []" :columns="$leaseColumns" :view-url="fn ($l) => route('finance.lease.show', $l->rental_contract_id)"
                    :compact="\App\Core\Support\Ui::compact()" :empty="request('q') ? __('core.empty.no_results') : __('finance::lease.none')" />
        <x-ui.pager :rows="$leases" />
        <x-ui.list-totals :rows="$leases" :grand="$grand ?? []" :columns="$leaseColumns" />
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
