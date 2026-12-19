{{--
    ⭐ ডেলিভারি ও নিয়ে যাওয়া — প্রতিটা অর্ডারের এখনকার ধাপ আর পরের ধাপের বোতাম (মালিক, ১৭ ডিসেম্বর ২০২৬; [[DeliveryController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal';
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $tone = ['preparing' => 'pending', 'ready' => 'info', 'out' => 'info', 'delivered' => 'success', 'collected' => 'success'];
    $columns = [
        ['key' => 'order_no', 'label' => __('restaurant::orders.order'), 'width' => '9rem',
         'render' => fn ($o) => new \Illuminate\Support\HtmlString('<a class="font-semibold text-(--color-link) hover:underline" href="'.e(route('restaurant.order.show', $o->id)).'">'.e($o->order_no).'</a>'
            .'<span class="block text-xs">'.e(__('restaurant::delivery.since', ['n' => $o->minutesOpen()])).'</span>')],
        ['key' => 'kind', 'label' => __('restaurant::orders.kind'), 'width' => '7rem', 'render' => fn ($o) => __('restaurant::orders.kind_'.$o->kind)],
        ['key' => 'guest', 'label' => __('restaurant::orders.guest_name'), 'width' => '10rem',
         'render' => fn ($o) => new \Illuminate\Support\HtmlString(e((string) $o->guest_name).($o->guest_phone ? '<span class="block text-xs">'.e($o->guest_phone).'</span>' : ''))],
        ['key' => 'address', 'label' => __('restaurant::orders.address'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($o) => new \Illuminate\Support\HtmlString(e($o->delivery_address ?? '—').($o->rider_name ? '<span class="block text-xs">'.e(__('restaurant::delivery.rider').': '.$o->rider_name.' '.$o->rider_phone).'</span>' : ''))],
        ['key' => 'total', 'label' => __('restaurant::orders.total'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($o) => $money($o->total())],
        ['key' => 'bill', 'label' => __('restaurant::delivery.bill'), 'width' => '10rem', 'render' => fn ($o) => ($o->invoice?->document_no ?? '—').' · '.__('restaurant::orders.status_'.$o->status)],
        ['key' => 'step', 'label' => __('restaurant::delivery.state'), 'width' => '9rem',
         'render' => fn ($o) => view('restaurant::partials.badge', ['tone' => $tone[$o->delivery_state] ?? 'draft', 'text' => __('restaurant::delivery.step_'.($o->delivery_state ?? 'preparing'))])],
        // ⓘ পরের ধাপের বোতাম সারিতেই — রাইডারের নাম লেখার ঘর লাগে
        ['key' => 'next', 'label' => __('restaurant::delivery.next'), 'width' => '16rem',
         'render' => fn ($o) => $canManage && ($next = $desk->next($o)) ? view('restaurant::delivery._next', ['o' => $o, 'next' => $next]) : ''],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.delivery') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.delivery')" :subtitle="__('restaurant::delivery.lead')">
        @if ($canOrder)
            <x-slot:actions><x-ui.button :href="route('restaurant.order.index')" tone="primary">{{ __('restaurant::delivery.new_order') }}</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>

    <div class="space-y-4" data-rest-delivery>
        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-delivery-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.delivery')" :count="(string) $orders->total()" :columns="$columns" search
                    :search-placeholder="__('restaurant::orders.order').' · '.__('restaurant::orders.guest_name').' · '.__('restaurant::orders.guest_phone')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['oldest', 'recent'])" :facets="$filters" />
            </form>
            <x-ui.table :empty="__('restaurant::delivery.none')" :rows="$orders" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand"
                        :row-attributes="fn ($o) => ['data-delivery-row' => $o->order_no, 'data-step' => $o->delivery_state]"
                        :row-menu="fn ($o) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::delivery($o, $desk->next($o), $canManage)])" />
            <x-ui.list-totals :rows="$orders" />
            <x-ui.pager :rows="$orders" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
