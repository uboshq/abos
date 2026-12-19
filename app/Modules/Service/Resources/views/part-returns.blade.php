{{-- ⭐ সার্ভিসের ফাঁক ২০৪ — যন্ত্রাংশ ফেরতের মিল ([[PartReturnListController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $toneOf = fn (string $where) => match ($where) { 'credited', 'replaced' => 'success', 'cancelled' => 'danger', 'not_sent' => 'draft', default => 'pending' };
    $columns = [
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($r) => $r->job ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $r->job->id])).'">'.e($r->job->document_no).'</a>') : null],
        ['key' => 'product', 'label' => __('service::field.picklist_part'), 'width' => '16rem', 'render' => fn ($r) => trim(($r->product?->code ?? '').' · '.($r->product?->name() ?? ''))],
        ['key' => 'qty', 'label' => __('service::field.qty'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => rtrim(rtrim((string) $r->qty, '0'), '.')],
        ['key' => 'paper', 'label' => __('service::field.part_return_paper'), 'width' => '10rem',
         'render' => fn ($r) => $r->purchaseReturn ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('purchase.return.show', $r->purchaseReturn)).'">'.e($r->purchaseReturn->document_no).'</a>') : null],
        ['key' => 'where', 'label' => __('service::field.part_return_where'), 'width' => '11rem',
         'render' => fn ($r) => \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', ['tone' => $toneOf($r->settlement()), 'text' => __('service::field.part_return_is.'.$r->settlement())])],
        ['key' => 'credit', 'label' => __('service::field.part_return_credit'), 'width' => '9rem', 'align' => 'end',
         'render' => fn ($r) => $r->settlement() === 'credited' ? \App\Core\Support\Money::format((string) $r->purchaseReturn?->total) : ''],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::one('show', __('service::field.show'), ['open' => __('service::field.part_returns_open'), 'all' => __('service::field.part_returns_all')], $show),
    ]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(
        trim(($r->job?->document_no ?? '').' · '.($r->product?->code ?? '')), __('service::field.part_return_is.'.$r->settlement()),
        $r->job ? route('service.job.show', ['job' => $r->job->id]) : null, $r->job?->document_no, [
            $r->purchaseReturn ? ['label' => __('service::field.part_return_paper'), 'icon' => 'eye', 'url' => route('purchase.return.show', $r->purchaseReturn)] : null,
            $r->settlement() === 'awaiting_replacement'
                ? ['label' => __('service::field.part_replacement_in'), 'icon' => 'check', 'url' => route('service.part_returns.replaced', $r), 'method' => 'post']
                : null,
        ]));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.part_returns_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.part_returns_title')" :subtitle="__('service::field.part_returns_credited', ['amount' => \App\Core\Support\Money::format($credited)])" />

    @error('replaced')<p class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p>@enderror

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-part-returns class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.part_returns_title')" :count="(string) $rows->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::field.part_returns_empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($r) => ['data-part-return-row' => $r->id, 'data-settlement' => $r->settlement()]"
                    :totals="$rows->isEmpty() ? [] : ['credit' => new HtmlString('<span data-part-returns-total>'.e(\App\Core\Support\Money::format((string) $rows->getCollection()->filter(fn ($r) => $r->settlement() === 'credited')->reduce(fn (string $s, $r) => bcadd($s, (string) ($r->purchaseReturn?->total ?? '0'), 4), '0'))).'</span>')]"
                    :totals-label="__('service::field.part_returns_lines', ['n' => $rows->count(), 'all' => $rows->total()])" />
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
