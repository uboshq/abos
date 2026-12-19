{{-- ⭐ সার্ভিসের ফাঁক ১৯১ — বেঞ্চের যন্ত্রাংশ তোলার তালিকা ([[PickListController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'warehouse', 'label' => __('service::field.picklist_store'), 'width' => '10rem'],
        ['key' => 'place', 'label' => __('service::field.picklist_place'), 'width' => '8rem'],
        ['key' => 'product', 'label' => __('service::field.picklist_part'), 'width' => '16rem', 'render' => fn ($r) => trim(($r['product']?->code ?? '').' · '.($r['product']?->name() ?? ''))],
        ['key' => 'qty', 'label' => __('service::field.qty'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['qty']],
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '11rem',
         'render' => fn ($r) => new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $r['job']->id])).'">'.e($r['job']->document_no).'</a>'.e($r['job']->bin ? ' · '.$r['job']->bin : ''))],
        ['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '10rem', 'render' => fn ($r) => $r['job']->technician?->name() ?? '—'],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::pick('technician', __('service::field.technician'), $technicians, '—')]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::job($r['job']);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.picklist_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.picklist_title')" :subtitle="now()->format('d/m/Y H:i')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-picklist class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.picklist_title')" :count="(string) $rows->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::field.picklist_empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($r) => ['data-pick-row' => $r['job']->id.'-'.$r['product']?->id]"
                    :totals="$rows->isEmpty() ? [] : ['qty' => '']"
                    :totals-label="__('service::field.picklist_lines', ['n' => $rows->count(), 'jobs' => $rows->pluck('job.id')->unique()->count()])" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
