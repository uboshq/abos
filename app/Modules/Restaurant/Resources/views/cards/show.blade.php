{{--
    ⭐ একটা মেনু কার্ডের পদ — অংশ ধরে, দাম (ফাঁকা = পণ্যের দাম), "শেষ" (86) (মালিক, ১৭ ডিসেম্বর ২০২৬; [[MenuCardController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পণ্য বাছা datalist দিয়ে, কোড ধরে খোঁজা।
--}}
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
@php
    $cell = fn (string $which) => fn ($i) => view('restaurant::cards._item', ['i' => $i, 'which' => $which, 'canManage' => $canManage, 'money' => $money]);
    $columns = [
        ['key' => 'section', 'label' => __('restaurant::cards.section'), 'width' => '10rem', 'render' => $cell('section')],
        ['key' => 'dish', 'label' => __('restaurant::cards.dish'), 'width' => '16rem', 'render' => fn ($i) => $i->product?->code.' · '.$i->product?->name()],
        ['key' => 'product_price', 'label' => __('restaurant::cards.product_price'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($i) => $money($i->product?->sale_price ?? 0)],
        ['key' => 'price', 'label' => __('restaurant::cards.price'), 'numeric' => true, 'width' => '9rem', 'render' => $cell('price')],
        ['key' => 'available', 'label' => __('restaurant::cards.available'), 'width' => '8rem',
         'render' => fn ($i) => view('restaurant::partials.badge', ['tone' => $i->is_available ? 'success' : 'danger', 'text' => $i->is_available ? __('restaurant::cards.available') : __('restaurant::cards.mark_sold_out')])],
        ['key' => 'save', 'label' => __('restaurant::cards.save'), 'width' => '6rem', 'render' => $cell('save')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $card->name() }}</x-slot:title>

    <x-ui.page-header :more="\App\Modules\Restaurant\Support\RestaurantRowMenu::cardMore($card)"
        :title="$card->code.' · '.$card->name()"
        :subtitle="__('restaurant::cards.channel_'.$card->channel).' · '.collect(str_split($card->days))->map(fn ($d) => __('restaurant::cards.day_'.$d))->implode(' ').' · '
            .($card->starts_at ? substr($card->starts_at, 0, 5).'–'.substr((string) $card->ends_at, 0, 5) : __('restaurant::cards.all_day'))" />

    <div class="space-y-4" data-menu-card="{{ $card->code }}">
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.card.item.add', $card->id) }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-card-add-item>
                @csrf
                <div class="sm:col-span-2"><x-ui.field name="product" list="card-products" :value="old('product')" required maxlength="80" autocomplete="off" :placeholder="__('restaurant::cards.pick_product')" :label="__('restaurant::cards.dish')" /></div>
                <datalist id="card-products">
                    @foreach ($products as $p)
                        <option value="{{ $p->code }} · {{ $p->name() }}"></option>
                    @endforeach
                </datalist>
                <x-ui.field name="section" :value="old('section')" maxlength="40" :label="__('restaurant::cards.section')" />
                <x-ui.field name="price" type="number" min="0" step="0.01" :value="old('price')" numeric :placeholder="__('restaurant::cards.price_hint')" :label="__('restaurant::cards.price')" />
                <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('restaurant::cards.add_item') }}</x-ui.button></div>
            </form>
            @foreach ($items as $i)
                <form id="item-{{ $i->id }}" method="POST" action="{{ route('restaurant.card.item.update', $i->id) }}">@csrf @method('PUT')</form>
            @endforeach
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-card-items class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::cards.items')" :count="(string) $items->total()" :columns="$columns" search :search-placeholder="__('restaurant::cards.dish')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['code', 'recent'])" :facets="$filters" />
            </form>
            <x-ui.table :empty="__('restaurant::cards.no_items')" :rows="$items" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                        :row-attributes="fn ($i) => ['data-card-item' => $i->product?->code, 'data-available' => $i->is_available ? '1' : '0']"
                        :row-menu="fn ($i) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::cardItem($i, $canManage, $canServe)])" />
            <x-ui.list-totals :rows="$items" />
            <x-ui.pager :rows="$items" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
