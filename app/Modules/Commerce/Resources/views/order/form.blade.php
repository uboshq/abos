{{--
    ⭐ অনলাইন অর্ডার হাতে নেওয়া — ফোনে বা কাউন্টারে (ডিজিটাল কমার্স D2, 18 Dec 2026)।
    ⓘ এন্ডলেস আইল একই ফর্ম: কাউন্টারে মাল নেই, দোকানের অন্য গুদাম থেকে অর্ডার, ক্রেতা শাখায় বা বাড়িতে পান।
    ⓘ দোকান বদলাতে উপরের ছোট ফর্ম (GET) — CSP-তে inline onchange চলে না, তাই বোতাম।
    ⛔ দাম ফর্মে নেই — দোকানের দামের তালিকা থেকে সেবা বসায় ([[OnlineOrders::place()]])।
--}}
@php
    $rows = max(8, count(old('lines', [])));
    $title = $fulfilment->value === 'aisle' ? __('commerce::order.new_aisle') : __('commerce::order.new');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$title" />
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4">
        <x-ui.errors />

        @if ($shop === null)
            <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-sm">
                <p class="mb-3">{{ __('commerce::order.no_shop') }}</p>
                @can('commerce.shop.manage')
                    <x-ui.button tone="primary" icon="plus" :href="route('commerce.shop.create')">{{ __('commerce::shop.new') }}</x-ui.button>
                @endcan
            </div>
        @else
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="fulfilment" value="{{ $fulfilment->value }}">
                <x-ui.select name="shop" id="pick-shop" :label="__('commerce::order.field.shop')" :options="$shops" :selected="$shop->id" required />
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::order.show_button') }}</x-ui.button>
            </form>

            <form method="POST" action="{{ route('commerce.order.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="shop" value="{{ $shop->id }}">

                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::order.section.customer') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <x-ui.select name="fulfilment" :label="__('commerce::order.field.fulfilment')" :options="$fulfilments"
                                     :selected="old('fulfilment', $fulfilment->value)" required />
                        <x-ui.select name="customer_id" :label="__('commerce::order.field.customer')" :options="$customers"
                                     :selected="old('customer_id')" placeholder="—" required />
                        <x-ui.field name="ship_name" :label="__('commerce::order.field.ship_name')" :value="old('ship_name')" autocomplete="off" />
                        <x-ui.field name="ship_phone" type="tel" inputmode="tel" :label="__('commerce::order.field.ship_phone')" :value="old('ship_phone')" autocomplete="off" />
                        <x-ui.field name="ship_address" :label="__('commerce::order.field.ship_address')" :value="old('ship_address')" autocomplete="off" />
                        <x-ui.field name="ship_area" :label="__('commerce::order.field.ship_area')" :value="old('ship_area')" autocomplete="off" />
                        <x-ui.select name="pickup_branch_id" :label="__('commerce::order.field.pickup_branch')" :options="$branches"
                                     :selected="old('pickup_branch_id', $shop->branch_id)" placeholder="—" />
                        <x-ui.field name="note" :label="__('commerce::order.field.note')" :value="old('note')" />
                        <x-ui.select name="pay_mode" :label="__('commerce::order.field.pay_mode')" :options="$payModes"
                                     :selected="old('pay_mode', 'cod')" required />
                    </div>
                </section>

                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-1 text-sm font-semibold">{{ __('commerce::order.section.lines') }}</h2>
                    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('commerce::order.add_hint') }}</p>
                    <div class="space-y-2">
                        @for ($i = 0; $i < $rows; $i++)
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div class="lg:col-span-3">
                                    <x-ui.select name="lines[{{ $i }}][product_id]" id="line-product-{{ $i }}" :label="__('commerce::order.field.product')"
                                                 :options="$products" :selected="old('lines.'.$i.'.product_id')" placeholder="—" />
                                </div>
                                <x-ui.field name="lines[{{ $i }}][qty]" id="line-qty-{{ $i }}" type="number" numeric step="any" min="0"
                                            :label="__('commerce::order.field.qty')" :value="old('lines.'.$i.'.qty')" />
                            </div>
                        @endfor
                    </div>
                </section>

                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" tone="primary">{{ __('commerce::order.action.place') }}</x-ui.button>
                    <x-ui.button tone="secondary" :href="route('commerce.order.index')">{{ __('core.action.cancel') }}</x-ui.button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
