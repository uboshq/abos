{{--
    ⭐ অর্ডার ব্যবস্থাপনা — নতুন অর্ডার আর চলা/পুরোনো অর্ডারের তালিকা (মালিক, ১৭ ডিসেম্বর ২০২৬; [[OrderController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; টেবিল কেবল বসে খাওয়ায়, ঠিকানা কেবল ডেলিভারিতে (সার্ভার দেখে)।
--}}
@php
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal';
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $tone = ['open' => 'info', 'billed' => 'pending', 'paid' => 'success', 'cancelled' => 'danger'];
    $columns = [
        ['key' => 'order_no', 'label' => __('restaurant::orders.order'), 'width' => '10rem',
         'render' => fn ($o) => new \Illuminate\Support\HtmlString('<a class="font-semibold text-(--color-link) hover:underline" href="'.e(route('restaurant.order.show', $o->id)).'">'.e($o->order_no).'</a>'
            .($o->guest_name ? '<span class="block text-xs text-(--color-ink-muted)">'.e($o->guest_name).'</span>' : ''))],
        ['key' => 'kind', 'label' => __('restaurant::orders.kind'), 'width' => '7rem', 'render' => fn ($o) => __('restaurant::orders.kind_'.$o->kind)],
        ['key' => 'table', 'label' => __('restaurant::orders.table'), 'width' => '7rem', 'render' => fn ($o) => $o->table?->label() ?? '—'],
        ['key' => 'covers', 'label' => __('restaurant::orders.covers'), 'numeric' => true, 'width' => '5rem'],
        ['key' => 'waiter', 'label' => __('restaurant::orders.waiter'), 'width' => '9rem', 'render' => fn ($o) => $o->waiter?->name],
        ['key' => 'since', 'label' => __('restaurant::orders.since'), 'width' => '7rem',
         'render' => fn ($o) => $o->isLive() ? __('restaurant::orders.minutes', ['n' => $o->minutesOpen()]) : $o->created_at?->format('d-m H:i')],
        ['key' => 'total', 'label' => __('restaurant::orders.total'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($o) => $money($o->total())],
        ['key' => 'status', 'label' => __('restaurant::orders.status'), 'width' => '8rem',
         'render' => fn ($o) => view('restaurant::partials.badge', ['tone' => $tone[$o->status] ?? 'draft', 'text' => __('restaurant::orders.status_'.$o->status)])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.orders') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.orders')" :subtitle="__('restaurant::orders.lead')" />

    <div class="space-y-4" data-rest-orders>
        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.order.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-order-new>
                @csrf
                <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::orders.new') }}</h2>
                <x-ui.select name="kind" :label="__('restaurant::orders.kind')" :selected="old('kind', 'dine_in')"
                    :options="collect(\App\Modules\Restaurant\Models\RestOrder::KINDS)->mapWithKeys(fn ($k) => [$k => __('restaurant::orders.kind_'.$k)])->all()" />
                <x-ui.select name="table_id" :label="__('restaurant::orders.table')" :selected="old('table_id', request('table'))" placeholder="—"
                    :options="$freeTables->mapWithKeys(fn ($t) => [$t->id => $t->label().' ('.$t->seats.')'.(in_array($tableStates[$t->id] ?? 'free', ['cleaning', 'reserved'], true) ? ' · '.__('restaurant::orders.table_'.$tableStates[$t->id]) : '')])->all()" />
                <x-ui.field name="covers" type="number" min="1" max="99" numeric :value="old('covers', 2)" :label="__('restaurant::orders.covers')" />
                <x-ui.select name="menu_card_id" :label="__('restaurant::orders.card')" :selected="old('menu_card_id')" :placeholder="__('restaurant::orders.card_now')"
                    :options="$cards->mapWithKeys(fn ($c) => [$c->id => $c->name()])->all()" />
                <x-ui.field name="guest_name" maxlength="80" :value="old('guest_name')" :label="__('restaurant::orders.guest_name')" />
                <x-ui.field name="guest_phone" maxlength="30" inputmode="tel" :value="old('guest_phone')" :label="__('restaurant::orders.guest_phone')" />
                <div class="sm:col-span-2"><x-ui.field name="delivery_address" maxlength="500" :value="old('delivery_address')" :label="__('restaurant::orders.address')" /></div>
                <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('restaurant::orders.open_btn') }}</x-ui.button></div>
            </form>
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-order-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.orders')" :count="(string) $orders->total()" :columns="$columns" search
                    :search-placeholder="__('restaurant::orders.order').' · '.__('restaurant::orders.guest_name').' · '.__('restaurant::orders.guest_phone')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['recent', 'oldest', 'number'])" :facets="$filters" view />
            </form>
            <x-ui.table :grid="request('view') === 'grid'" :empty="__('restaurant::orders.none')" :rows="$orders" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand"
                        :row-attributes="fn ($o) => ['data-order-row' => $o->order_no]"
                        :row-menu="fn ($o) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::order($o)])" />
            <x-ui.list-totals :rows="$orders" />
            <x-ui.pager :rows="$orders" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
