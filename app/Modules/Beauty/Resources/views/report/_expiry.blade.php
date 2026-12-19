{{-- ⭐ মেয়াদ — বাছা দিনের পরের ৩০ দিনে যা শেষ হবে, আর সেই মাসে এ পর্যন্ত মেয়াদ পেরিয়ে আয়ে যাওয়া
     ([[\App\Modules\Beauty\Reports\BeautyPrepaidReports::expiry()]]). সারির ⋮ — অতিথি খুলুন, আবার বিক্রি। --}}
@php
    $sorts = ['day' => __('beauty::report.day'), 'left' => __('beauty::report.left'), 'customer' => __('beauty::report.customer')];
    $columns = [
        ['key' => 'kind', 'label' => __('beauty::report.kind'), 'width' => '8rem', 'render' => fn ($r) => __('beauty::report.kinds.'.$r['kind'])],
        ['key' => 'what', 'label' => __('beauty::report.what'), 'width' => '12rem'],
        ['key' => 'customer', 'label' => __('beauty::report.customer'), 'width' => '12rem'],
        ['key' => 'branch', 'label' => __('beauty::report.branch'), 'width' => '10rem'],
        ['key' => 'day', 'label' => __('beauty::report.day'), 'width' => '7rem', 'render' => fn ($r) => \Carbon\CarbonImmutable::parse($r['day'])->format('d/m/Y')],
        ['key' => 'units', 'label' => __('beauty::report.units_left'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => $r['units'] ?? '—'],
        ['key' => 'left', 'label' => __('beauty::report.left'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['left'])],
    ];
@endphp
<x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
<div data-boxed data-report-table="expiry" class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
    <form id="list-form" method="GET" class="contents" data-report-filter>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.toolbar :title="__('beauty::report.tab.expiry')" :count="(string) count($rows)" :columns="$columns" :search="false" :sort="$sorts" :facets="$filters" :density="false" />
    </form>
    @foreach (['soon' => $soon, 'gone' => $gone] as $part => $list)
        <section data-report-table="expiry-{{ $part }}" class="border-t border-(--color-border)">
            <h2 class="px-4 pt-3 font-semibold">{{ __('beauty::report.'.$part) }}</h2>
            <p class="px-4 pb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.'.$part.'_hint') }}</p>
            <x-ui.table :empty="__('beauty::report.none')" :rows="$list" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="['left' => $totals[$part]]"
                        :row-attributes="fn ($r) => ['data-report-row' => $r['public_id']]"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::reportGuest($r, __('beauty::report.'.$part))])" />
            <x-ui.list-totals :rows="count($list)" :totals="[['label' => __('beauty::report.left'), 'value' => $money($totals[$part])]]" />
        </section>
    @endforeach
</div>
</x-ui.filter-layout>
