{{-- ⭐ সার্ভিসের ফাঁক ১৪৫ — আজ কে কখন নিতে আসছেন ([[PickupController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'pickup_slot_at', 'label' => __('service::field.pickup_time'), 'width' => '7rem', 'render' => fn ($j) => $j->pickup_slot_at?->format('H:i')],
        ['key' => 'document_no', 'label' => __('service::field.job_no'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '14rem', 'render' => fn ($j) => trim($j->customer_name.' · '.$j->customer_phone, ' ·')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '12rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'bin', 'label' => __('service::field.bin'), 'width' => '7rem'],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::day('day', __('service::field.pickups_day'), $day->toDateString())]);
    $rowMenu = fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.pickups_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.pickups_title')" :subtitle="$day->format('d/m/Y')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-pickups class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.pickups_title')" :count="(string) $jobs->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$jobs" :columns="$columns" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
