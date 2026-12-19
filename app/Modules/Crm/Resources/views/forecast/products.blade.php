{{--
    ⭐ CRM দ্বিতীয় ফাঁক ৮ — পণ্য ধরে পাইপলাইন আর পূর্বাভাস। নিয়ম [[Forecasts::byProduct()]]-এ; এখানে কেবল চেহারা।
--}}
@php
    $ym = $month->format('Y-m');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::forecast.products_title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::forecast.products_title') . ' · ' . $month->format('M Y')" :subtitle="__('crm::forecast.products_note')" />
    </x-slot:header>

    <form id="list-form" method="GET" action="{{ route('crm.forecast.products') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        @if ($canManage)
            <x-ui.select name="person" id="forecast-person" :label="__('crm::forecast.person')"
                         :options="['' => __('crm::forecast.everyone')] + $team->pluck('name', 'id')->all()" :selected="(string) ($person ?? '')" />
        @endif
        <x-ui.button type="submit" tone="secondary">{{ __('crm::forecast.show') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('crm.forecast.index', ['month' => $ym])">{{ __('crm::forecast.back') }}</x-ui.button>
    </form>

    @if ($rows === [])
        <x-ui.empty-state :message="__('crm::forecast.none_products')" />
    @else
        @php
            $money = fn ($v) => $v === null || bccomp((string) $v, '0', 2) === 0 ? '-' : \App\Core\Support\Money::format($v);
            $productRows = collect($rows)->map(fn ($row, $productId) => $row + ['product_id' => (int) $productId])->values();
            $columns = array_merge([
                ['key' => 'product', 'label' => __('crm::forecast.product'), 'render' => fn ($r) => $r['product_id'] === 0 ? __('crm::forecast.no_product') : ($names[$r['product_id']] ?? '-')],
                ['key' => 'qty', 'label' => __('crm::forecast.qty'), 'numeric' => true, 'width' => '7rem',
                 'render' => fn ($r) => $r['product_id'] === 0 ? '-' : rtrim(rtrim(number_format((float) $r['qty'], 4, '.', ','), '0'), '.')],
                ['key' => 'deals', 'label' => __('crm::forecast.deals'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r['deals']],
            ], array_map(fn ($col) => ['key' => 'c_'.$col, 'label' => __('crm::forecast.col.'.$col), 'numeric' => true, 'render' => fn ($r) => $money($r[$col])], $cols));
        @endphp
        {{-- ⓘ পণ্য ধরে পূর্বাভাস — হিসাবের রিপোর্ট ([[Forecasts::byProduct()]]), সারি পণ্য, রেকর্ড নয়; সর্বমোট নিচে --}}
        <section data-boxed data-forecast-products class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.table :rows="$productRows" :columns="$columns" :empty="__('crm::forecast.none_products')" />
            <dl class="flex flex-wrap justify-end gap-x-6 gap-y-1 border-t border-(--color-border) px-4 py-2 text-sm">
                <dt class="font-semibold">{{ __('crm::forecast.total') }}</dt>
                @foreach ($cols as $col)
                    <dd><span class="text-(--color-ink-muted)">{{ __('crm::forecast.col.' . $col) }}</span> <b class="tabular-nums">{{ $money($totals[$col]) }}</b></dd>
                @endforeach
            </dl>
        </section>
    @endif
</x-layouts.app>
