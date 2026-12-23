{{-- ⭐ বাইরে কাজ করানো — কোন কারিগরের কাছে কোন আদেশের মাল, কবে গেল, ফিরল কি না (প্রোডাকশন স্যুট); পাঠানো-ফেরত আদেশের পাতায় --}}
@php
    $cost = auth()->user()?->can('inventory.cost.view') ?? false;
    $columns = [
        ['key' => 'order', 'label' => __('production::doc.order'), 'width' => '9rem', 'render' => fn ($j) => $j->order?->document_no],
        ['key' => 'product', 'label' => __('production::field.product'), 'width' => '14rem', 'render' => fn ($j) => $j->order?->product?->name()],
        ['key' => 'worker', 'label' => __('production::field.job_worker'), 'width' => '14rem', 'render' => fn ($j) => $j->workCenter?->code.' · '.$j->workCenter?->name()],
        ['key' => 'sent_on', 'label' => __('production::field.sent_on'), 'width' => '8rem', 'render' => fn ($j) => \App\Core\Support\DateFormat::format($j->sent_on)],
        ['key' => 'sent_note', 'label' => __('production::field.sent_note'), 'width' => '14rem', 'render' => fn ($j) => $j->sent_note],
        ['key' => 'status', 'label' => __('production::field.status'), 'width' => '9rem',
         'render' => fn ($j) => $j->isOut() ? __('production::field.job_out') : __('production::field.job_back').' · '.\App\Core\Support\DateFormat::format($j->returned_on)],
        ['key' => 'charge', 'label' => __('production::field.job_charge'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         'render' => fn ($j) => $cost && ! $j->isOut() ? '৳'.\App\Core\Support\Money::format((string) $j->charge) : ''],
        ['key' => 'bill_no', 'label' => __('production::field.bill_no'), 'width' => '8rem', 'render' => fn ($j) => $j->bill_no],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.job_work') }}</x-slot:title>

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('production::menu.job_work')"
                          :count="trans_choice('production::message.jw_count', $jobs->total(), ['count' => $jobs->total()])"
                          :columns="$columns"
                          :search-placeholder="__('production::field.jw_search')"
                          :sort="$sortOptions" :facets="$filters" />
        </form>

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('production::message.no_job_work')"
            :rows="$jobs"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns"
            :grand="$charges !== null ? ['charge' => $charges] : []"
            :row-menu="fn ($j) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::jobWork($j)])" />

        <x-ui.pager :rows="$jobs" />
        <x-ui.list-totals :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
