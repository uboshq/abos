{{-- ⭐ বিউটি B4 — ভিজিটের পরের মতামত ([[RetentionController::reviews()]]); শাখার দেয়াল মডেলের স্কোপে.
     ⓘ ABOS তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি (খারাপ, তারা), খোঁজা, সাজানো, ⋮ মেনু, পাতা, যোগফল। --}}
@php
    $columns = [
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($r, $i) => $rows->firstItem() + $i],
        ['key' => 'when', 'label' => __('beauty::retention.when'), 'width' => '9rem', 'render' => fn ($r) => $r->answered_at?->format('d/m/Y H:i')],
        ['key' => 'name', 'label' => __('beauty::guest.name'), 'width' => '14rem',
            'render' => fn ($r) => $names->has($r->customer_id)
                ? new \Illuminate\Support\HtmlString('<a href="'.e(route('beauty.customer.show', $names->get($r->customer_id))).'" class="text-(--color-link) hover:underline">'.e($names->get($r->customer_id)->name()).'</a>')
                : '—'],
        ['key' => 'stars', 'label' => __('beauty::retention.stars'), 'width' => '7rem',
            'render' => fn ($r) => view('beauty::retention.partials.stars', ['rating' => (int) $r->rating])],
        ['key' => 'comment', 'label' => __('beauty::retention.comment'), 'wrap' => true, 'render' => fn ($r) => $r->comment ?? '—'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::retention.reviews_title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::retention.reviews_title')" :subtitle="__('beauty::retention.reviews_hint')" />

    <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
        <span data-review-average>{{ __('beauty::retention.average') }}: <b>{{ $average !== null ? bcadd((string) $average, '0.05', 1) : '—' }}</b> ★</span>
        <span class="text-(--color-ink-muted)">{{ __('beauty::retention.asked', ['n' => $asked]) }}</span>
    </div>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::retention.reviews_title')">
    <div data-boxed data-reviews class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::retention.reviews_title')"
                :count="trans_choice('beauty::list.crm.rows', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::list.crm.search')"
                :sort="$sortOptions"
                :facets="$filters"
                view />
        </form>

        <x-ui.table
            :row-menu="fn ($r) => view('beauty::retention.partials.review-menu', ['r' => $r, 'guest' => $names->get($r->customer_id)])"
            :row-attributes="fn ($r) => ['data-review-row' => $r->public_id]"
            :empty="$q !== '' || $bad ? __('core.empty.no_results') : __('beauty::retention.no_reviews')"
            :rows="$rows"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
