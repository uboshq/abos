{{-- ⭐ সার্ভিসের ফাঁক ১২১ — গ্রাহক "না" বলা কাজ ([[DeclinedWorkController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::field.job_no'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'consent_at', 'label' => __('service::field.declined_on'), 'width' => '9rem', 'render' => fn ($j) => $j->consent_at?->format('d/m/Y')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '14rem', 'render' => fn ($j) => trim($j->customer_name.' · '.$j->customer_phone, ' ·')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '12rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'quote_total', 'label' => __('service::field.declined_amount'), 'width' => '8rem', 'render' => fn ($j) => \App\Core\Support\Money::format((string) $j->quote_total)],
        ['key' => 'action', 'label' => '', 'width' => '10rem',
         'render' => fn ($j) => $j->declined_estimate_id
             ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.estimate.show', ['estimate' => $j->declined_estimate_id])).'">'.e(__('service::field.declined_open_estimate')).'</a>')
             : new HtmlString('<form method="POST" action="'.e(route('service.declined.estimate', ['job' => $j->id])).'">'.\Illuminate\Support\Facades\Blade::render('@csrf').'<button type="submit" class="text-(--color-link) hover:underline">'.e(__('service::field.declined_make_estimate')).'</button></form>')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
    $rowMenu = fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $j->document_no, __('service::field.declined_title'),
        route('service.job.show', ['job' => $j->id]), (string) $j->document_no, [
            $j->declined_estimate_id
                ? ['label' => __('service::field.declined_open_estimate'), 'icon' => 'paper', 'url' => route('service.estimate.show', ['estimate' => $j->declined_estimate_id])]
                : ['label' => __('service::field.declined_make_estimate'), 'icon' => 'plus', 'url' => route('service.declined.estimate', ['job' => $j->id]), 'method' => 'post'],
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.declined_title') }}</x-slot:title>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-declined class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.declined_title')" :count="(string) $jobs->total()" :columns="$columns" :search-placeholder="__('service::field.search')" />
        </form>

        <x-ui.table :row-menu="$rowMenu" :empty="$q ? __('core.empty.no_results') : __('service::message.no_rows')"
                    :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />

        <x-ui.list-totals :rows="$jobs" :columns="$columns" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
