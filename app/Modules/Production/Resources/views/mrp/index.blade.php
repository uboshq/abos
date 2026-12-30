{{--
    ⭐ MRP — কী বানাতে আর কী কিনতে হবে ([[MaterialPlanController]]; প্রোডাকশন স্যুট ধাপ ৩, ২২ ডিসেম্বর ২০২৬)।
    ⓘ দুই তালিকা: "বানাতে হবে" (চালু BOM-এর পণ্য) আর "কিনতে হবে" (কাঁচামাল); নিচে এক চাপের দুই বোতাম। ছাঁকনির ঘর নেই —
      হিসাবটা গোটা কোম্পানির আজকের ছবি (রেস্টুরেন্টের বাজারের তালিকার মতো)।
--}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $qty = fn ($v) => \App\Core\Support\Money::quantity((string) $v, 3);
    $unit = fn ($r) => (string) $r['product']->unit?->code;

    $by = fn ($r) => bccomp((string) $r['net'], '0', 4) <= 0 ? '' : new \Illuminate\Support\HtmlString(
        $r['start_by'] === null
            ? e(__('production::field.mrp_now'))
            : '<span '.($r['late'] ? 'class="text-(--color-danger)" data-mrp-late' : '').'>'.e(\App\Core\Support\DateFormat::format($r['start_by'])).($r['late'] ? ' · '.e(__('production::field.mrp_late')) : '').'</span>');

    $makeColumns = [
        ['key' => 'item', 'label' => __('production::field.product'), 'width' => '16rem', 'render' => fn ($r) => $r['product']->name()],
        ['key' => 'bom', 'label' => __('production::field.bom'), 'width' => '8rem', 'render' => fn ($r) => $r['bom']->code.' v'.$r['bom']->version],
        ['key' => 'sales', 'label' => __('production::field.mrp_sales'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['sales'])],
        ['key' => 'demand', 'label' => __('production::field.mrp_demand'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['demand'])],
        ['key' => 'min', 'label' => __('production::field.mrp_min'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['min'])],
        ['key' => 'on_hand', 'label' => __('production::field.mrp_on_hand'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['on_hand'])],
        ['key' => 'coming', 'label' => __('production::field.mrp_coming'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['coming'])],
        ['key' => 'net', 'label' => __('production::field.mrp_to_make'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['net']).' '.$unit($r)],
        ['key' => 'start_by', 'label' => __('production::field.mrp_start_by'), 'width' => '9rem', 'render' => $by],
    ];

    $buyColumns = [
        ['key' => 'item', 'label' => __('production::field.line_product'), 'width' => '16rem', 'render' => fn ($r) => $r['product']->name()],
        ['key' => 'demand', 'label' => __('production::field.mrp_demand'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['demand'])],
        ['key' => 'min', 'label' => __('production::field.mrp_min'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['min'])],
        ['key' => 'on_hand', 'label' => __('production::field.mrp_on_hand'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['on_hand'])],
        ['key' => 'coming', 'label' => __('production::field.mrp_on_order'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['coming'])],
        ['key' => 'net', 'label' => __('production::field.mrp_to_buy'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $qty($r['net']).' '.$unit($r)],
        ['key' => 'start_by', 'label' => __('production::field.mrp_order_by'), 'width' => '9rem', 'render' => $by],
        ['key' => 'rate', 'label' => __('production::field.mrp_rate'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $money($r['rate'])],
        ['key' => 'cost', 'label' => __('production::field.mrp_cost'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r['cost'])],
    ];

    $toMake = count(array_filter($plan['make'], fn ($r) => bccomp($r['net'], '0', 4) > 0));
    $toBuy = count(array_filter($plan['buy'], fn ($r) => bccomp($r['net'], '0', 4) > 0));
    $empty = ['sections' => [], 'count' => 0, 'counted' => false];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.mrp') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.mrp')" :subtitle="__('production::message.mrp_lead')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
            @if (session('saved_link'))
                <a href="{{ session('saved_link') }}" class="underline">{{ __('production::action.open') }}</a>
            @endif
        </div>
    @endif

    <x-ui.errors />

    <div class="space-y-4" data-mrp>
        <x-ui.filter-layout :filters="$empty" form="mrp-make" :noun="__('production::section.mrp_make')">
        <div data-boxed data-mrp-make class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('production::section.mrp_make')" :count="(string) $toMake" :columns="$makeColumns" :search="false" :filter="false" />
            <x-ui.table :rows="$plan['make']" :columns="$makeColumns" :empty="__('production::message.mrp_no_boms')"
                        :row-menu="fn ($r) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::planRow($r)])" />
            @can('production.order.manage')
                @if ($toMake > 0)
                    <form id="mrp-make" method="POST" action="{{ route('production.mrp.make') }}" class="flex flex-wrap items-end justify-end gap-3 p-3"
                          data-confirm="{{ __('production::message.mrp_sure_make', ['count' => $toMake]) }}">
                        @csrf
                        <x-ui.select name="warehouse_id" :label="__('production::field.warehouse')"
                                     :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all()"
                                     :selected="$warehouses->first()?->id" required />
                        <x-ui.button type="submit" tone="primary" icon="plus">{{ __('production::action.mrp_make', ['count' => $toMake]) }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </div>
        </x-ui.filter-layout>

        <x-ui.filter-layout :filters="$empty" form="mrp-buy" :noun="__('production::section.mrp_buy')">
        <div data-boxed data-mrp-buy class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('production::section.mrp_buy')" :count="(string) $toBuy" :columns="$buyColumns" :search="false" :filter="false" />
            <x-ui.table :rows="$plan['buy']" :columns="$buyColumns" :empty="__('production::message.mrp_nothing_to_buy')" :grand="['cost' => $plan['total']]"
                        :row-menu="fn ($r) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::planRow($r)])" />
            <div class="flex flex-wrap items-center justify-end gap-3 p-3">
                <p class="text-sm font-semibold tabular-nums" data-mrp-total>{{ __('production::field.mrp_cost') }}: {{ $money($plan['total']) }}</p>
                @can('production.order.manage')
                    @if ($canBuy && $toBuy > 0)
                        <form id="mrp-buy" method="POST" action="{{ route('production.mrp.buy') }}" data-confirm="{{ __('production::message.mrp_sure_buy', ['count' => $toBuy]) }}">
                            @csrf
                            <x-ui.button type="submit" tone="primary" icon="purchase">{{ __('production::action.mrp_buy', ['count' => $toBuy]) }}</x-ui.button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
