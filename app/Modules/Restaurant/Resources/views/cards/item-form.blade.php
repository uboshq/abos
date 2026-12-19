{{--
    ⭐ কার্ডের একটা পদ — অংশ, কার্ডের দাম (ফাঁকা = পণ্যের দাম), ক্রম (CO, 19 ডিসেম্বর 2026: সারির ভেতরের ঘর আলাদা ফর্মে; [[MenuCardController::editItem()]])।
--}}
@php
    $i = $item;
    $title = __('restaurant::cards.edit_item', ['dish' => ($i->product?->code ?? '').' · '.($i->product?->name() ?? '')]);
    $price = $i->price !== null ? str_replace(',', '', \App\Core\Support\Money::quantity((string) $i->price, 2)) : null;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>
    <x-slot:header>
        <x-ui.page-header :title="$title" :subtitle="$i->card?->code.' · '.$i->card?->name()" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" data-card-item-form action="{{ route('restaurant.card.item.update', $i->id) }}">
        @csrf
        @method('PUT')
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="section" :label="__('restaurant::cards.section')" :value="old('section', $i->section)" maxlength="40" />
                <x-ui.field name="price" type="number" numeric :label="__('restaurant::cards.price')" :value="old('price', $price)" min="0" step="0.01"
                    :hint="__('restaurant::cards.price_hint').' '.__('restaurant::cards.product_price').': '.\App\Core\Support\Money::format((string) ($i->product?->sale_price ?? 0), 2)" />
                <x-ui.field name="sort" type="number" numeric :label="__('restaurant::cards.sort')" :value="old('sort', $i->sort)" min="0" max="9999" />
            </div>
        </section>
        <x-ui.form-actions :cancel="route('restaurant.card.show', $i->menu_card_id)" :save="__('restaurant::cards.save')" />
    </form>
</x-layouts.app>
