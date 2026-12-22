{{-- ⭐ বাজারের তালিকা — আগামীকাল কোন কাঁচামাল কতটা কিনতে হবে ([[MarketListController]]; মালিক, ২২ ডিসেম্বর ২০২৬) --}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $qty = fn ($v) => \App\Core\Support\Money::quantity((string) $v, 3);
    $columns = [
        ['key' => 'item', 'label' => __('restaurant::market.item'), 'width' => '16rem', 'render' => fn ($r) => $r['product']->name()],
        ['key' => 'unit', 'label' => __('restaurant::market.unit'), 'width' => '6rem', 'render' => fn ($r) => (string) $r['product']->unit?->code],
        ['key' => 'per_day', 'label' => __('restaurant::market.per_day'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['per_day'])],
        ['key' => 'in_stock', 'label' => __('restaurant::market.in_stock'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['in_stock'])],
        ['key' => 'to_buy', 'label' => __('restaurant::market.to_buy'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['to_buy'])],
        ['key' => 'rate', 'label' => __('restaurant::market.rate'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $money($r['rate'])],
        ['key' => 'cost', 'label' => __('restaurant::market.cost'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r['cost'])],
    ];
    /*
     * ⛔ কেনা দাম আর খরচ কেবল `inventory.cost.view`-এ (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬) — পাতাটা খোলে `restaurant.view`-এ, যা ওয়েটার আর
     *   রান্নাঘরেরও আছে; অথচ পণ্যের কেনা দাম সারা সফটওয়্যারে ঐ চাবির পেছনে ([[Inventory module.php]] 'purchase_price')। চাবি না থাকলে কী আর কতটা কিনতে হবে দেখায়, দাম নয়।
     */
    $seesCost = (bool) auth()->user()?->can('inventory.cost.view');
    if (! $seesCost) {
        $columns = array_values(array_filter($columns, fn (array $c) => ! in_array($c['key'], ['rate', 'cost'], true)));
    }
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::market.title') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::market.title')" :subtitle="__('restaurant::market.lead', ['days' => $days])">
        <x-slot:actions>
            @if (\Illuminate\Support\Facades\Route::has('purchase.direct.create'))
                @can('purchase.bill.create')
                    <x-ui.button tone="primary" :href="route('purchase.direct.create')" data-market-buy>{{ __('restaurant::market.buy_now') }}</x-ui.button>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="space-y-4" data-rest-market>
        <form id="market-form" method="GET" class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <x-ui.field name="days" type="number" min="1" max="60" :value="$days" :label="__('restaurant::market.days')" class="w-28" />
            <x-ui.field name="for" type="number" min="1" max="14" :value="$for" :label="__('restaurant::market.for')" class="w-28" />
            <x-ui.button type="submit">{{ __('restaurant::market.show') }}</x-ui.button>
        </form>

        @if ($list['rows'] === [])
            <p class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm text-(--color-ink-muted)" data-market-empty>{{ __('restaurant::market.empty') }}</p>
        @else
            {{-- ⓘ তালিকার ঘরের ছাঁচ (সব রেস্টুরেন্ট তালিকার মতো); ছাঁকনির ঘর নেই — দিন আর কত দিনের বাজার উপরের ফর্মে --}}
            <x-ui.filter-layout :filters="['sections' => [], 'count' => 0, 'counted' => false]" form="market-form" :noun="__('restaurant::market.title')">
            <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <x-ui.toolbar :title="__('restaurant::market.title')" :count="(string) count($list['rows'])" :columns="$columns" :search="false" :filter="false" />
                <x-ui.table :rows="$list['rows']" :columns="$columns" :view-url="fn ($r) => route(...$r['product']->drillRoute())" :grand="$seesCost ? ['cost' => $list['total']] : []" />
                @if ($seesCost)
                    <p class="p-3 text-end text-sm font-semibold tabular-nums" data-market-total>{{ __('restaurant::market.total') }}: {{ $money($list['total']) }}</p>
                @endif
            </div>
            </x-ui.filter-layout>
        @endif
    </div>
</x-layouts.app>
