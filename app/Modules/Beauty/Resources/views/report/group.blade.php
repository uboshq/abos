{{-- ⭐ বিউটি — গ্রুপের এক পাতা ([[GroupReportController]], [[BeautyGroupReport]]): কোম্পানি ধরে এক সারি, নিচে যোগ; খাতা মেশে না --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $columns = [
        ['key' => 'name', 'label' => __('beauty::group.company'), 'width' => '14rem'],
        ['key' => 'service', 'label' => __('beauty::group.service'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($c) => $money($c['service'])],
        ['key' => 'product', 'label' => __('beauty::group.product'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($c) => $money($c['product'])],
        ['key' => 'billed', 'label' => __('beauty::group.billed'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($c) => $money($c['billed'])],
        ['key' => 'bills', 'label' => __('beauty::group.bills'), 'numeric' => true, 'total' => 'quantity', 'width' => '5rem'],
        ['key' => 'booked', 'label' => __('beauty::group.booked'), 'numeric' => true, 'total' => 'quantity', 'width' => '5rem'],
        ['key' => 'served', 'label' => __('beauty::group.served'), 'numeric' => true, 'total' => 'quantity', 'width' => '5rem'],
        ['key' => 'no_show', 'label' => __('beauty::group.no_show'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($c) => $c['no_show'].' ('.$c['no_show_rate'].'%)'],
        ['key' => 'guests', 'label' => __('beauty::group.guests'), 'numeric' => true, 'total' => 'quantity', 'width' => '5rem'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::group.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::group.title')" :subtitle="$from->format('d/m/Y').' — '.$to->format('d/m/Y')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
    <div data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-group-filter>
            <x-ui.toolbar :title="__('beauty::group.title')" :search="false" :facets="$filters" :density="false" />
        </form>
    </div>

    <section data-boxed data-group-companies class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
        <x-ui.table :empty="__('beauty::group.empty')" :rows="$companies" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="array_intersect_key($total, array_flip(['service', 'product', 'billed', 'bills', 'booked', 'served', 'guests']))"
                    :row-attributes="fn ($c) => ['data-group-company' => $c['id']]"
                    :row-menu="fn ($c) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::groupCompany($c)])" />
        <x-ui.list-totals :rows="count($companies)" :totals="[
            ['label' => __('beauty::group.billed'), 'value' => $money($total['billed']), 'tone' => 'ok'],
            ['label' => __('beauty::group.booked'), 'value' => (string) $total['booked']],
            ['label' => __('beauty::group.no_show'), 'value' => $total['no_show'].' ('.$total['no_show_rate'].'%)', 'tone' => 'bad'],
        ]" />
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
