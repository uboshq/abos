{{-- ⭐ সার্ভিসের ফাঁক ২৫৯ — একটা যন্ত্রের পাতা আর সার্ভিসের ইতিহাস ([[EquipmentController::show()]]) --}}
@php
    $historyColumns = [
        ['key' => 'document_no', 'label' => __('service::field.kpi_variance_job'), 'width' => '9rem',
         'render' => fn ($j) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'received_at', 'label' => __('service::field.equipment_received'), 'width' => '8rem', 'render' => fn ($j) => $j->received_at?->format('d/m/Y')],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '9rem', 'render' => fn ($j) => __('service::field.state_is.'.$j->status)],
        ['key' => 'problem', 'label' => __('service::field.equipment_problem'), 'width' => '20rem', 'wrap' => true, 'render' => fn ($j) => \Illuminate\Support\Str::limit((string) $j->problem, 80)],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
@endphp
<x-layouts.app :menu="$menu">
    <x-ui.errors />
    <x-slot:title>{{ $equipment->tagNo() }} · {{ $equipment->name }}</x-slot:title>

    <x-ui.page-header :more="\App\Modules\Service\Support\ServiceRowMenu::more($equipment->tagNo(), [['label' => __('service::field.print_tag'), 'icon' => 'printer', 'url' => route('service.equipment.tag', ['equipment' => $equipment->id]), 'blank' => true]])"
                      :title="$equipment->tagNo().' · '.$equipment->name" :subtitle="trim($equipment->brand.' '.$equipment->model.' '.$equipment->serial_no)" />

    <section data-boxed data-equipment-detail class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
            <dt class="text-(--color-ink-muted)">{{ __('service::field.customer') }}</dt><dd>{{ $equipment->customer_name }} {{ $equipment->customer_phone }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_location') }}</dt><dd>{{ $equipment->location ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_installed') }}</dt><dd>{{ $equipment->installed_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_interval') }}</dt><dd>{{ $equipment->interval_months ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_csv.last_service_on') }}</dt><dd>{{ $equipment->last_service_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_csv.next_service_on') }}</dt><dd>{{ $equipment->next_service_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_warranty_until') }}</dt><dd>{{ $equipment->warranty_until?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_contract') }}</dt>
            <dd>@if ($equipment->contract)<a class="text-(--color-link) underline" href="{{ route('service.contract.show', ['contract' => $equipment->contract_id]) }}">{{ $equipment->contract->document_no }}</a>@else — @endif</dd>
        </dl>
        @if ($equipment->note)<p class="mt-2">{{ $equipment->note }}</p>@endif
    </section>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-equipment-history class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.equipment_history')" :count="(string) $jobs->total()" :columns="$historyColumns" />
        </form>
        <x-ui.table :row-menu="fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j)" :empty="__('service::message.no_rows')" :rows="$jobs"
                    :compact="\App\Core\Support\Ui::compact()" :columns="$historyColumns" :row-attributes="fn ($j) => ['data-equipment-job' => $j->id]" />
        <x-ui.list-totals :rows="$jobs" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
