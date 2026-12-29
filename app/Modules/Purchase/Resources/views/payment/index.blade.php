{{--
    পরিশোধের তালিকা — সবচেয়ে নতুনটা উপরে।

    এখানে লোকে আসে "আজ কাকে কত দিলাম" দেখতে, তাই তারিখই প্রথম কলাম আর
    সাম্প্রতিকটাই ডিফল্ট বাছাই।
--}}
@php
    $columns = [
        ['key' => 'trx_date', 'label' => __('purchase::field.date'), 'width' => '7rem',
         'render' => fn ($p) => \App\Core\Support\DateFormat::format($p->trx_date)],
        ['key' => 'document_no', 'label' => __('core.print.document_no'), 'width' => '13rem',
         'render' => fn ($p) => view('purchase::components.doc-link', [
             'document' => $p, 'route' => 'purchase.payment.show'])],
        ['key' => 'supplier', 'label' => __('purchase::field.supplier'),
         'render' => fn ($p) => $p->supplier?->name()],
        ['key' => 'account', 'label' => __('purchase::field.account'), 'width' => '11rem',
         'render' => fn ($p) => $p->account?->name()],
        ['key' => 'amount', 'total' => 'money', 'label' => __('purchase::field.amount'), 'numeric' => true, 'width' => '10rem',
         'render' => fn ($p) => \App\Core\Support\Money::format($p->amount)],
        ['key' => 'status', 'label' => __('purchase::field.state'), 'width' => '8rem',
         'render' => fn ($p) => view('purchase::components.status-badge', ['document' => $p])],
    ];
    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের ঘরগুলো, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::dates(__('core.list_filter.date')),
        \App\Core\ListFilter\Facets::flag('cancelled', __('purchase::action.show_cancelled')),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('purchase::menu.payments') }}</x-slot:title>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('purchase::menu.payments')" :count="trans_choice('core.count.records', $payments->total(), ['count' => $payments->total()])"
                :columns="$columns" :search-placeholder="__('purchase::message.payment_search')"
                          :sort="$sortOptions">
        <x-slot:actions>
            @can('purchase.payment.create')
                    <x-ui.button tone="primary" icon="plus" :href="route('purchase.payment.create')">
                        {{ __('purchase::action.new_payment') }}
                    </x-ui.button>
                @endcan
        </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :grand="$grand ?? []"
            :row-menu="fn ($d) => view('purchase::payment.partials.row-menu', ['payment' => $d])"
            :empty="$q ? __('core.empty.no_results') : __('purchase::message.no_payments')"
            :rows="$payments"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns" />

        <x-ui.pager :rows="$payments" />
        {{-- তালিকার যোগফল — পর্দা কেবল **ঘোষণা করে**।

             ⓘ দেখানো হবে কি না সেটা রূপ ঠিক করে ([[Ui::listFoot]]), তাই
             এখানে কোনো রূপের নাম লেখা নেই। --}}
        <x-ui.list-totals :totals="[
            ['value' => __('core.list.rows', ['count' => number_format($totals['rows'])])],
            ['label' => __('core.list.whole_total'), 'value' => \App\Core\Support\Money::format($totals['money'])],
        ]" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
