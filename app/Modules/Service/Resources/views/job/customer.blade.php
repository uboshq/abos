{{-- ⭐ সার্ভিসের ফাঁক ১৬৯ — এক গ্রাহকের সব কাজ ([[CustomerJobsController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a data-customer-job class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'received_at', 'label' => __('service::field.received_at'), 'width' => '8rem', 'render' => fn ($j) => $j->received_at?->format('d/m/Y')],
        ['key' => 'device', 'label' => __('service::field.device'), 'width' => '12rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'problem', 'label' => __('service::field.problem'), 'width' => '16rem'],
        ['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '9rem', 'render' => fn ($j) => $j->technician?->name() ?? '—'],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '8rem', 'render' => fn ($j) => __('service::field.state_is.'.$j->status).($j->rework_of_id ? ' ↺' : '')],
        ['key' => 'bill', 'label' => __('service::field.cust_bill'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($j) => $j->invoice ? '৳'.\App\Core\Support\Money::format((string) $j->invoice->total) : '—'],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.cust_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.cust_title')" :subtitle="trim(($name ?? '').' · '.$phone, ' ·')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-customer-jobs class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.list-totals :rows="$rows" :totals="$totals" />
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.cust_title')" :count="(string) $rows->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
