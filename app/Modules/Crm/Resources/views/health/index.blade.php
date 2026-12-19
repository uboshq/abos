{{-- ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য, কম স্কোর আগে ([[HealthController]], [[CustomerHealth]]) --}}
@php
    $columns = [
        ['key' => 'customer', 'label' => __('crm::health.customer'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('customer.show', $r->customer_id)).'">'.e((string) $r->customer?->nameWithPoint()).'</a>')],
        ['key' => 'score', 'label' => __('crm::health.score'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r->score],
        ['key' => 'band', 'label' => __('crm::health.band'), 'width' => '10rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e(__('crm::health.bands.'.$r->band))
            .($r->band === 'at_risk' && $r->previous_band !== null && $r->band_changed_at?->greaterThan($fresh) ? ' '.view('crm::partials.badge', ['text' => __('crm::health.newly')])->render() : ''))],
        ['key' => 'why', 'label' => __('crm::health.why'), 'wrap' => true,
         'render' => fn ($r) => collect($r->reasons)->map(fn ($x) => __('crm::health.reasons.'.$x['code']).' ('.($x['points'] > 0 ? '+' : '').$x['points'].')')->join(' · ')],
        ['key' => 'as_of', 'label' => __('crm::health.as_of'), 'width' => '8rem', 'render' => fn ($r) => $r->computed_at?->format('d M Y')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::health.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::health.title')" :subtitle="__('crm::health.title_note')" />
    </x-slot:header>

    <section data-boxed data-health-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        @foreach ($totals as $key => $count)
            <a href="{{ route('crm.health.index', ['band' => $key]) }}" class="block">
                <p class="text-xs text-(--color-ink-muted)">{{ __('crm::health.bands.' . $key) }}</p>
                <p class="font-semibold tabular-nums">{{ $count }}</p>
            </a>
        @endforeach
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::health.average') }}</p><p class="font-semibold tabular-nums">{{ $average }}</p></div>
    </section>

    @if ($band)
        <p class="mb-3 text-sm">{{ __('crm::health.showing', ['band' => __('crm::health.bands.' . $band)]) }}
            <a class="text-(--color-link) underline" href="{{ route('crm.health.index') }}">{{ __('crm::health.all') }}</a></p>
    @endif

{{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['amount_low', 'amount_high'])" :title="__('crm::health.title')"
                          :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-health' => $r->public_id]" :view-url="fn ($r) => route('customer.show', $r->customer_id)" :empty="__('crm::health.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
