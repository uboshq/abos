{{-- ⭐ E2 (1 Jan 2028) — দোকান থেকে চাওয়া দর; উদ্ধৃতি খোলে বিক্রয়ের পর্দায় ([[QuoteController::index()]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $quoteUrl = fn ($r) => $canOpen && $r->quotation ? route('sales.quotation.show', $r->quotation->id) : null;
    $columns = [
        ['key' => 'quotation', 'label' => __('commerce::quote.col.quotation'), 'width' => '10rem', 'render' => fn ($r) => $quoteUrl($r)
            ? new HtmlString('<a href="'.e($quoteUrl($r)).'" class="underline">'.e($r->quotation->document_no).'</a>') : $r->quotation?->document_no],
        ['key' => 'shop', 'label' => __('commerce::quote.col.shop'), 'width' => '7rem', 'render' => fn ($r) => $r->storefront?->code],
        ['key' => 'buyer', 'label' => __('commerce::quote.col.buyer'), 'width' => '12rem', 'render' => fn ($r) => $r->customer?->nameWithPoint()],
        ['key' => 'note', 'label' => __('commerce::quote.col.note'), 'width' => '14rem', 'wrap' => true],
        ['key' => 'total', 'label' => __('commerce::quote.col.total'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         'raw' => fn ($r) => (string) ($r->quotation?->total ?? '0'), 'render' => fn ($r) => \App\Core\Support\Money::format(($r->quotation?->total ?? 0), 2)],
        ['key' => 'status', 'label' => __('commerce::quote.col.status'), 'width' => '8rem', 'render' => fn ($r) => $r->quotation ? __('sales::quotation.status.'.$r->quotation->effectiveStatus()) : ''],
        ['key' => 'created_at', 'label' => __('commerce::quote.col.asked'), 'width' => '9rem', 'render' => fn ($r) => $r->created_at?->format('d M Y H:i')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
    $rowMenu = fn ($r) => CommerceRowMenu::menu((string) ($r->quotation?->document_no ?? $r->customer?->nameWithPoint()),
        $r->quotation ? __('sales::quotation.status.'.$r->quotation->effectiveStatus()) : '', $quoteUrl($r), $r->quotation?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quote.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::quote.list_note') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::quote.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::quote.none')" :rows="$rows" :grand="$grand ?? []" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
