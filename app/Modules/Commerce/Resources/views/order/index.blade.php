{{--
    ⭐ অনলাইন অর্ডারের তালিকা — ডিজিটাল কমার্স D2 (18 Dec 2026)।
    ⓘ এক তালিকা, তিন দরজা: সব অর্ডার, দোকান থেকে নেওয়া, হোম ডেলিভারি ($only)। পুরো মান-বার: খোঁজা, ছাঁকনি, সাজানো, দেখা, কলাম।
    ⓘ ঝুঁকি বেশি হলে লাল দাগ — অর্ডার আটকায় না, কর্মী ফোন করে মিলিয়ে নেন।
--}}
@php
    $open = fn ($o) => '<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('commerce.order.show', $o)).'">';
    // ⓘ পুরো শ্রেণি-নাম লেখা — Tailwind জোড়া-লাগানো নাম খুঁজে পায় না
    $tone = [
        'placed' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
        'ready' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'handed_over' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'cancelled' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $risky = \App\Modules\Commerce\Services\OnlineOrders::RISKY_FROM;
    $title = $only ? __('commerce::menu.'.$only->value) : __('commerce::menu.orders');
    $columns = [
        ['key' => 'no', 'label' => __('commerce::order.field.no'), 'width' => '9rem',
         // ⭐ E7 — উপহারের অর্ডারে 🎁, বার্তা চিহ্নের শিরোনামে (পিকআপ আর ডেলিভারির তালিকাও এই পাতা)
         'render' => fn ($o) => new \Illuminate\Support\HtmlString($open($o).e($o->salesOrder?->document_no ?? '#'.$o->id).'</a>'
             .($o->is_gift ? ' <span title="'.e(__('commerce::gift.mark').($o->gift_message ? ': '.\Illuminate\Support\Str::limit($o->gift_message, 120) : '')).'">🎁<span class="sr-only">'.e(__('commerce::gift.mark')).'</span></span>' : ''))],
        ['key' => 'date', 'label' => __('commerce::order.field.date'), 'width' => '8rem',
         'render' => fn ($o) => $o->created_at?->format('d M Y H:i') ?? '—'],
        ['key' => 'customer', 'label' => __('commerce::order.field.customer'),
         'render' => fn ($o) => trim(($o->customer?->code ?? '').' · '.($o->customer?->nameWithPoint() ?? $o->ship_name ?? '').($o->ship_name && $o->customer && $o->ship_name !== $o->customer->name() ? ' ('.$o->ship_name.')' : ''), ' ·')],
        ['key' => 'phone', 'label' => __('commerce::order.field.ship_phone'), 'width' => '9rem',
         'render' => fn ($o) => $o->ship_phone ?: '—'],
        ['key' => 'shop', 'label' => __('commerce::order.field.shop'), 'width' => '8rem',
         'render' => fn ($o) => $o->storefront?->code ?? '—'],
        ['key' => 'fulfilment', 'label' => __('commerce::order.field.fulfilment'), 'width' => '9rem',
         'render' => fn ($o) => __('commerce::order.fulfilment.'.$o->fulfilment->value)],
        ['key' => 'total', 'label' => __('commerce::order.field.total'), 'numeric' => true, 'width' => '8rem', 'total' => 'money',
         'render' => fn ($o) => \App\Core\Support\Money::format((string) ($o->salesOrder?->total ?? '0'))],
        ['key' => 'risk', 'label' => __('commerce::order.field.risk'), 'numeric' => true, 'width' => '6rem',
         'render' => fn ($o) => $o->risk_score >= $risky
             ? new \Illuminate\Support\HtmlString('<span class="font-semibold text-(--color-badge-danger-ink)" title="'.e(__('commerce::order.risky')).'">'.e((string) $o->risk_score).'</span>')
             : (string) $o->risk_score],
        ['key' => 'status', 'label' => __('commerce::order.field.status'), 'width' => '8rem',
         'render' => fn ($o) => new \Illuminate\Support\HtmlString('<span class="rounded-full px-2 py-0.5 text-xs font-semibold '.$tone[$o->status->value].'">'
             .e(__('commerce::order.status.'.$o->status->value)).'</span>')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="$title"
                :count="trans_choice('commerce::order.count', $orders->total(), ['count' => $orders->total()])"
                :columns="$columns"
                :search-placeholder="__('commerce::order.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('commerce.order.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('commerce.order.create', $only ? ['fulfilment' => $only->value] : [])">
                            {{ __('commerce::order.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :view-url="fn ($o) => route('commerce.order.show', $o)"
            :grand="$grand ?? []"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('commerce::order.none')"
            :rows="$orders"
            :columns="$columns" />

        <x-ui.list-totals :rows="$orders" :grand="$grand ?? []" :columns="$columns" />
        <x-ui.pager :rows="$orders" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
