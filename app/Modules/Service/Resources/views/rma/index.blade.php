@php
    use Illuminate\Support\HtmlString;

    $link = fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>');
    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => $link],
        ['key' => 'rma_case_id', 'label' => __('service::field.rma_case'), 'width' => '9rem', 'render' => fn ($j) => $j->rma?->case_no],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '13rem', 'render' => fn ($j) => $j->deviceName().($j->imei1 ? ' · '.$j->imei1 : '')],
        ['key' => 'sent_to', 'label' => __('service::field.sent_to'), 'width' => '12rem', 'render' => fn ($j) => $j->rma?->sent_to_name],
        ['key' => 'courier', 'label' => __('service::field.courier'), 'width' => '11rem', 'render' => fn ($j) => trim($j->courier.' '.$j->tracking_no)],
        ['key' => 'sent_on', 'label' => __('service::field.sent_on'), 'width' => '7rem', 'render' => fn ($j) => $j->rma?->sent_on?->format('d/m/Y')],
        ['key' => 'expected_back_on', 'label' => __('service::field.expected_back_on'), 'width' => '8rem',
         'render' => fn ($j) => $j->expected_back_on === null ? null
             : ($j->status === \App\Modules\Service\Models\JobCard::SENT_TO_BRAND && $j->expected_back_on->isPast()
                 ? new HtmlString('<span class="font-semibold text-(--color-danger)">'.e($j->expected_back_on->format('d/m/Y')).'</span>')
                 : $j->expected_back_on->format('d/m/Y'))],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '8rem', 'render' => fn ($j) => __('service::field.state_is.'.$j->status)],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
    $rowMenu = fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.rma') }}</x-slot:title>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.rma')" :count="(string) $jobs->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rma')" :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$jobs" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
