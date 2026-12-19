{{-- ⭐ S6 — সামনের ১৪ দিনের আর পেরিয়ে যাওয়া রক্ষণাবেক্ষণ ([[ContractController::visits()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'due_on', 'label' => __('service::field.due_on'), 'width' => '8rem',
         'render' => fn ($v) => $v->due_on->isPast() ? new HtmlString('<span class="font-semibold text-(--color-danger)">'.e($v->due_on->format('d/m/Y')).'</span>') : $v->due_on->format('d/m/Y')],
        ['key' => 'contract', 'label' => __('service::field.contract_no'), 'width' => '9rem',
         'render' => fn ($v) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.contract.show', ['contract' => $v->contract_id])).'">'.e($v->contract?->document_no).'</a>')],
        ['key' => 'title', 'label' => __('service::field.contract_title'), 'width' => '14rem', 'render' => fn ($v) => $v->contract?->title],
        ['key' => 'customer', 'label' => __('service::field.customer'), 'width' => '14rem', 'render' => fn ($v) => trim(($v->contract?->customer?->nameWithPoint() ?? '').' · '.($v->contract?->customer?->phone ?? ''), ' ·')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($v) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $v->contract?->document_no, $v->due_on->format('d/m/Y'),
        route('service.contract.show', ['contract' => $v->contract_id]), (string) $v->contract?->document_no));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.visits_due') }}</x-slot:title>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.visits_due')" :count="(string) $visits->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_visits')" :rows="$visits" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$visits" />
        <x-ui.pager :rows="$visits" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
