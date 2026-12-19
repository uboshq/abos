{{-- ⭐ অতিথির জীবনভর মূল্য (পরিকল্পনার সারি ৭৯) — বাছা দিন পর্যন্ত ([[\App\Modules\Beauty\Reports\BeautyReports::guests()]]).
     সারির ⋮ — অতিথি খুলুন, প্যাকেজ/ওয়ালেট বিক্রি। --}}
@php
    $sorts = ['value' => __('beauty::report.guest_value'), 'visits' => __('beauty::report.visits'), 'last' => __('beauty::report.last_visit'), 'customer' => __('beauty::report.customer')];
    $day = fn (?string $d) => $d !== null ? \Carbon\CarbonImmutable::parse($d)->format('d/m/Y') : '—';
    $columns = [
        ['key' => 'customer', 'label' => __('beauty::report.customer'), 'width' => '14rem'],
        ['key' => 'visits', 'label' => __('beauty::report.visits'), 'numeric' => true, 'total' => 'shown', 'width' => '5rem'],
        ['key' => 'first', 'label' => __('beauty::report.first_visit'), 'width' => '7rem', 'render' => fn ($r) => $day($r['first'])],
        ['key' => 'last', 'label' => __('beauty::report.last_visit'), 'width' => '7rem', 'render' => fn ($r) => $day($r['last'])],
        ['key' => 'bills', 'label' => __('beauty::report.guest_bills'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['bills'])],
        ['key' => 'returns', 'label' => __('beauty::report.guest_returns'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['returns'])],
        ['key' => 'prepaid', 'label' => __('beauty::report.guest_prepaid'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['prepaid'])],
        ['key' => 'value', 'label' => __('beauty::report.guest_value'), 'numeric' => true, 'total' => 'money', 'width' => '8rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span class="font-semibold" data-guest-value>'.e($money($r['value'])).'</span>')],
        ['key' => 'average', 'label' => __('beauty::report.guest_average'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['average'])],
    ];
    $grand = $totals + ['visits' => (string) array_sum(array_column($rows, 'visits'))];
@endphp
<p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.guests_value_hint', ['n' => \App\Modules\Beauty\Reports\BeautyReports::GUEST_ROWS]) }}</p>
<x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
<div data-boxed data-report-table="guests" class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
    <form id="list-form" method="GET" class="contents" data-report-filter>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.toolbar :title="__('beauty::report.tab.guests')" :count="(string) count($rows)" :columns="$columns" :search="false" :sort="$sorts" :facets="$filters" :density="false" />
    </form>
    <x-ui.table :empty="__('beauty::report.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand"
                :row-attributes="fn ($r) => ['data-report-row' => $r['customer_key'] ?? $r['customer_id']]"
                :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::reportGuest($r, (string) $r['visits'])])" />
    <x-ui.list-totals :rows="count($rows)" :totals="collect($totals)->map(fn ($v, $k) => ['label' => __('beauty::report.guest_'.$k), 'value' => $money($v)])->values()->all()" />
</div>
</x-ui.filter-layout>
