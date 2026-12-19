{{--
    ⭐ টেবিল বুকিং — দিন ধরে তালিকা, নতুন বুকিং, টেবিল দেওয়া, বসানো, না-আসা, বাতিল (মালিক, ১৭ ডিসেম্বর ২০২৬; [[ReservationController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php($tone = ['booked' => 'info', 'seated' => 'success', 'no_show' => 'danger', 'cancelled' => 'danger'])
@php
    $tableOptions = $tables->mapWithKeys(fn ($t) => [$t->id => $t->label().' ('.$t->seats.')'])->all();
    $columns = [
        ['key' => 'when', 'label' => __('restaurant::bookings.when'), 'width' => '8rem', 'render' => fn ($b) => $b->starts_at->format('H:i').'–'.$b->endsAt()->format('H:i')],
        ['key' => 'guest', 'label' => __('restaurant::bookings.guest_name'), 'width' => '12rem', 'wrap' => true,
         'render' => fn ($b) => new \Illuminate\Support\HtmlString(e($b->guest_name).'<span class="block text-xs">'.e($b->guest_phone.($b->note ? ' · '.$b->note : '')).'</span>')],
        ['key' => 'party_size', 'label' => __('restaurant::bookings.party_size'), 'numeric' => true, 'total' => 'shown', 'width' => '5rem'],
        // ⓘ টেবিল দেওয়া সারিতেই — বাছাইয়ের ঘর লাগে; মেনু এখানে নিয়ে আসে
        ['key' => 'table', 'label' => __('restaurant::bookings.table'), 'width' => '14rem',
         'render' => fn ($b) => $b->status === 'booked' && $canManage ? view('restaurant::reservation._assign', ['b' => $b, 'tableOptions' => $tableOptions]) : ($b->table?->label() ?? '—')],
        ['key' => 'status', 'label' => __('restaurant::bookings.status'), 'width' => '9rem',
         'render' => fn ($b) => new \Illuminate\Support\HtmlString(view('restaurant::partials.badge', ['tone' => $tone[$b->status] ?? 'draft', 'text' => __('restaurant::bookings.status_'.$b->status)])->render()
            .($b->order ? '<a class="block text-xs text-(--color-link) hover:underline" href="'.e(route('restaurant.order.show', $b->order->id)).'">'.e($b->order->order_no).'</a>' : ''))],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.reservation') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.reservation')" :subtitle="__('restaurant::bookings.lead')" />

    <div class="space-y-4" data-rest-bookings>
        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.reservation.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-booking-new>
                @csrf
                <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::bookings.new') }}</h2>
                <x-ui.field name="guest_name" :value="old('guest_name')" required maxlength="80" :label="__('restaurant::bookings.guest_name')" />
                <x-ui.field name="guest_phone" :value="old('guest_phone')" required maxlength="30" inputmode="tel" :label="__('restaurant::bookings.guest_phone')" />
                <x-ui.field name="party_size" type="number" min="1" max="200" :value="old('party_size', 2)" required numeric :label="__('restaurant::bookings.party_size')" />
                <x-ui.select name="table_id" :label="__('restaurant::bookings.table')" :options="$tableOptions" :selected="old('table_id')" :placeholder="__('restaurant::bookings.later')" />
                <x-ui.field id="booking-date" name="date" type="date" :value="old('date', $day->toDateString())" required :label="__('restaurant::bookings.date')" />
                <x-ui.field name="time" type="time" :value="old('time', '19:30')" required :label="__('restaurant::bookings.time')" />
                <x-ui.field name="minutes" type="number" min="15" max="600" step="15" :value="old('minutes', 90)" numeric :label="__('restaurant::bookings.minutes')" />
                <x-ui.field name="note" :value="old('note')" maxlength="300" :label="__('restaurant::bookings.note')" />
                <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('restaurant::bookings.book_btn') }}</x-ui.button></div>
            </form>
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-booking-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.reservation')" :count="(string) $bookings->total()" :columns="$columns" search
                    :search-placeholder="__('restaurant::bookings.guest_name').' · '.__('restaurant::bookings.guest_phone')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['time', 'recent'])" :facets="$filters" />
            </form>
            <x-ui.table :empty="__('restaurant::bookings.none')" :rows="$bookings" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                        :grand="['party_size' => (string) $bookings->getCollection()->sum('party_size')]"
                        :row-attributes="fn ($b) => ['data-booking-row' => $b->id, 'data-status' => $b->status]"
                        :row-menu="fn ($b) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::booking($b, $canManage, $canSeat)])" />
            <x-ui.list-totals :rows="$bookings" />
            <x-ui.pager :rows="$bookings" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
