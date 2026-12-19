{{-- ⭐ CRM চতুর্থ ফাঁক ৩০ — CRM-এর রপ্তানির খাতা ([[CrmExportLogController]]) --}}
@php
    $columns = [
        ['key' => 'when', 'label' => __('crm::exports.when'), 'width' => '10rem', 'render' => fn ($r) => $r->created_at?->format('d M Y, H:i')],
        ['key' => 'who', 'label' => __('crm::exports.who'), 'width' => '10rem', 'render' => fn ($r) => $r->who()],
        ['key' => 'page', 'label' => __('crm::exports.page'), 'wrap' => true,
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e($r->route).'<span class="block text-xs text-(--color-ink-muted)">'.e($r->filterSummary()).'</span>')],
        ['key' => 'rows', 'label' => __('crm::exports.rows'), 'numeric' => true, 'width' => '7rem', 'total' => 'quantity', 'raw' => fn ($r) => (string) $r->row_count,
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e((string) $r->row_count).(isset($r->filters['_capped_at']) ? ' '.view('crm::partials.badge', ['tone' => 'pending', 'text' => __('crm::exports.capped')])->render() : ''))],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::exports.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::exports.title')" :subtitle="__('crm::exports.title_note', ['max' => $max])" />
    </x-slot:header>

    <p data-exports-totals class="mb-3 text-sm">{{ __('crm::exports.totals', $totals) }}</p>

    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :title="__('crm::exports.title')"
                          :columns="$columns" :search-placeholder="__('crm::exports.page')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-export-row' => true]" :row-menu="fn ($r) => view('crm::exports.row-menu', ['row' => $r])" :empty="__('crm::exports.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
