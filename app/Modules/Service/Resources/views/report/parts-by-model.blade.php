{{-- ⭐ সার্ভিসের ফাঁক 248 — মডেল ধরে যন্ত্রাংশের ব্যবহার ([[OpsReports::partsByModel()]]) --}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;

    $num = fn ($q) => rtrim(rtrim((string) $q, '0'), '.');
    $columns = [
        ['key' => 'brand', 'label' => __('service::field.brand'), 'width' => '9rem'],
        ['key' => 'model', 'label' => __('service::field.model'), 'width' => '11rem'],
        ['key' => 'part', 'label' => __('service::field.parts_by_model_part'), 'width' => '15rem'],
        ['key' => 'jobs', 'label' => __('service::field.kpi_t_jobs'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['jobs']],
        ['key' => 'qty', 'label' => __('service::field.parts_by_model_qty'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => $num($r['qty'])],
        ['key' => 'amount', 'label' => __('service::field.parts_by_model_amount'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($r) => Money::format($r['amount'])],
    ];
    $rows = collect($usage['rows']);
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('service::menu.parts_by_model'))]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(
        trim($r['brand'].' '.$r['model']).' · '.$r['part'], $num($r['qty']), null, (string) $r['part']));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.parts_by_model') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.parts_by_model')" :subtitle="__('service::field.parts_by_model_hint').' · '.$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />
    @error('from')<p class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p>@enderror

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-parts-by-model class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::menu.parts_by_model')" :count="(string) $rows->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($r) => ['data-part-usage' => true]"
                    :totals="['qty' => $num($usage['qty']), 'amount' => new HtmlString('<span data-parts-amount>'.e(Money::format($usage['amount'])).'</span>')]"
                    :totals-label="__('service::field.kpi_travel_total')" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
