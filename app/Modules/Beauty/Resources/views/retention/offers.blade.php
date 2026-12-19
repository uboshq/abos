{{-- ⭐ বিউটি — অফার আর তার ফল ([[\App\Modules\Beauty\Http\Controllers\Retention\OfferController::index()]]); "ফিরেছেন" = মেয়াদের ভেতরে বুকিং.
     ⓘ ABOS তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি (তারিখ, উপলক্ষ, ফিরেছেন), খোঁজা, সাজানো, ⋮ মেনু, পাতা। --}}
@php
    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($r, $i) => $rows->firstItem() + $i],
        ['key' => 'sent_at', 'label' => __('beauty::retention.offer.sent_at'), 'width' => '8rem', 'render' => fn ($r) => $r['sent_at']->format('d/m/Y')],
        ['key' => 'occasion', 'label' => __('beauty::retention.offer.occasion'), 'width' => '9rem', 'render' => fn ($r) => __('beauty::retention.offer.occasions.'.$r['occasion'])],
        ['key' => 'customer', 'label' => __('beauty::retention.offer.customer'), 'width' => '14rem',
            'render' => fn ($r) => $r['customer_key'] !== null
                ? new \Illuminate\Support\HtmlString('<a href="'.e(route('beauty.customer.show', $r['customer_key'])).'" class="text-(--color-link) hover:underline">'.e($r['customer']).'</a>')
                : $r['customer']],
        ['key' => 'percent', 'label' => __('beauty::retention.offer.percent_col'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => $r['percent'] > 0 ? $r['percent'].'%' : '—'],
        ['key' => 'coupon', 'label' => __('beauty::retention.offer.coupon_col'), 'width' => '8rem',
            'render' => fn ($r) => ! $r['coupon'] ? '—' : __($r['coupon_used'] ? 'beauty::retention.offer.used' : 'beauty::retention.offer.not_used')],
        ['key' => 'valid_to', 'label' => __('beauty::retention.offer.valid_to'), 'width' => '8rem', 'render' => fn ($r) => $r['valid_to']->format('d/m/Y')],
        ['key' => 'returned', 'label' => __('beauty::retention.offer.returned'), 'width' => '8rem',
            'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span data-offer-returned="'.($r['returned_at'] !== null ? 'yes' : 'no').'">'.e($r['returned_at']?->format('d/m/Y') ?? '—').'</span>')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::retention.offer.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::retention.offer.title')" :subtitle="__('beauty::retention.offer.hint')" />
    <x-ui.errors />

    @if (! $greetReady) <p class="mb-2 text-sm text-(--color-ink-muted)" data-offer-greet-off>{{ __('beauty::retention.offer.greet_off') }}</p> @endif
    @if (! $winbackReady) <p class="mb-2 text-sm text-(--color-ink-muted)" data-offer-winback-off>{{ __('beauty::retention.offer.not_set') }}</p> @endif

    @if ($by !== [])
        <section data-boxed data-offer-results class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3">
            @foreach ($by as $kind => $v)
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-offer-result="{{ $kind }}">
                    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::retention.offer.occasions.'.$kind) }}</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $v['rate'] }}% <span class="text-xs font-normal text-(--color-ink-muted)">{{ __('beauty::retention.offer.rate') }}</span></p>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::retention.offer.sent_n') }} {{ $v['sent'] }} · {{ __('beauty::retention.offer.returned_n') }} {{ $v['returned'] }} · {{ __('beauty::retention.offer.coupons_used') }} {{ $v['used'] }}</p>
                </div>
            @endforeach
        </section>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::retention.offer.title')">
    <div data-boxed data-offer-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::retention.offer.title')"
                :count="trans_choice('beauty::list.crm.rows', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::list.crm.search')"
                :sort="$sortOptions"
                :facets="$filters"
                view />
        </form>

        <x-ui.table
            :row-menu="fn ($r) => view('beauty::retention.partials.offer-menu', ['r' => $r])"
            :row-attributes="fn ($r) => ['data-offer-row' => $r['public_id']]"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::retention.offer.none')"
            :rows="$rows"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :totals="[
            ['label' => __('beauty::retention.offer.returned_n'), 'value' => (string) collect($rows->items())->whereNotNull('returned_at')->count()],
        ]" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
