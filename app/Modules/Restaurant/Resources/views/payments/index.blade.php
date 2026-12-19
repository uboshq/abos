{{--
    ⭐ রেস্টুরেন্টের পেমেন্ট — দিনের বিল, এসেছে, বাকি, পথ আর ওয়েটার ধরে (মালিক, ১৭ ডিসেম্বর ২০২৬; [[PaymentController]])।
    ⓘ কেবল পড়া — টাকা নেওয়া কাউন্টারে। Alpine নেই — CSP-নিরাপদ।
--}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $columns = [
        ['key' => 'order', 'label' => __('restaurant::payments.order'), 'width' => '9rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('restaurant.order.show', $r['order']->id)).'">'.e($r['order']->order_no).'</a>')],
        ['key' => 'table', 'label' => __('restaurant::payments.table'), 'width' => '7rem', 'render' => fn ($r) => $r['order']->table?->code ?? __('restaurant::orders.kind_'.$r['order']->kind)],
        ['key' => 'bill', 'label' => __('restaurant::payments.bill'), 'width' => '9rem', 'render' => fn ($r) => $r['order']->invoice?->document_no],
        ['key' => 'total', 'label' => __('restaurant::payments.total'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['total'])],
        ['key' => 'paid', 'label' => __('restaurant::payments.received'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['paid'])],
        ['key' => 'due', 'label' => __('restaurant::payments.due'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($r) => $money($r['due'])],
        ['key' => 'receipts', 'label' => __('restaurant::payments.receipts'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($r) => collect($r['receipts'])->map(fn ($v) => $v->document_no.' · '.\Illuminate\Support\Str::headline((string) ($v->instrument ?: 'cash')).' · '.$money($v->amount))->implode(' / ')],
        ['key' => 'status', 'label' => __('restaurant::payments.status'), 'width' => '8rem',
         'render' => fn ($r) => view('restaurant::partials.badge', ['tone' => $r['order']->status === 'paid' ? 'success' : 'pending', 'text' => __('restaurant::orders.status_'.$r['order']->status)])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.payments') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.payments')" :subtitle="__('restaurant::payments.lead')" />

    <div class="space-y-4" data-rest-payments>
        @include('restaurant::partials.no-branch')

        <section class="grid gap-3 sm:grid-cols-3" data-payments-summary>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.billed') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-sum-billed>{{ $money($sum['billed']) }}</p>
            </div>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.paid') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-sum-paid>{{ $money($sum['paid']) }}</p>
            </div>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.waiting') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-sum-waiting>{{ $sum['waiting'] }}</p>
            </div>
        </section>

        <div class="grid gap-3 sm:grid-cols-2">
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-payments-by-way>
                <h2 class="mb-2 font-semibold">{{ __('restaurant::payments.by_way') }}</h2>
                @forelse ($sum['by_way'] as $way => $amount)
                    <p class="flex justify-between text-sm"><span>{{ \Illuminate\Support\Str::headline($way) }}</span><span class="tabular-nums">{{ $money($amount) }}</span></p>
                @empty
                    <p class="text-sm text-(--color-ink-muted)">—</p>
                @endforelse
            </section>
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-payments-by-waiter>
                <h2 class="mb-2 font-semibold">{{ __('restaurant::payments.by_waiter') }}</h2>
                @forelse ($sum['by_waiter'] as $waiter => $amount)
                    <p class="flex justify-between text-sm"><span>{{ $waiter }}</span><span class="tabular-nums">{{ $money($amount) }}</span></p>
                @empty
                    <p class="text-sm text-(--color-ink-muted)">—</p>
                @endforelse
            </section>
        </div>

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-payments-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.payments')" :count="(string) $rows->total()" :columns="$columns" search :search-placeholder="__('restaurant::payments.order')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['time', 'recent'])" :facets="$filters" />
            </form>
            <x-ui.table :empty="__('restaurant::payments.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="['total' => $sum['billed'], 'paid' => $sum['paid'], 'due' => bcsub((string) $sum['billed'], (string) $sum['paid'], 4)]"
                        :row-attributes="fn ($r) => ['data-payment-row' => $r['order']->order_no]"
                        :row-menu="fn ($r) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::payment($r)])" />
            <x-ui.list-totals :rows="$rows" :totals="[
                ['label' => __('restaurant::payments.billed'), 'value' => $money($sum['billed'])],
                ['label' => __('restaurant::payments.paid'), 'value' => $money($sum['paid']), 'tone' => 'ok'],
            ]" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
