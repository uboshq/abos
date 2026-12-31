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
         'raw' => fn ($o) => $o->status->value === 'cancelled' ? '0' : (string) ($o->salesOrder?->total ?? '0'),
         'render' => fn ($o) => \App\Core\Support\Money::format((string) ($o->salesOrder?->total ?? '0'))],
        ['key' => 'risk', 'label' => __('commerce::order.field.risk'), 'numeric' => true, 'width' => '6rem',
         'render' => fn ($o) => $o->risk_score >= $risky
             ? new \Illuminate\Support\HtmlString('<span class="font-semibold text-(--color-badge-danger-ink)" title="'.e(__('commerce::order.risky')).'">'.e((string) $o->risk_score).'</span>')
             : (string) $o->risk_score],
        ['key' => 'status', 'label' => __('commerce::order.field.status'), 'width' => '8rem',
         'render' => fn ($o) => new \Illuminate\Support\HtmlString('<span class="rounded-full px-2 py-0.5 text-xs font-semibold '.$tone[$o->status->value].'">'
             .e(__('commerce::order.status.'.$o->status->value)).'</span>'
             // ⭐ গ্যাপ ২৯ — আটকানো অর্ডার তালিকায়ও চোখে পড়ে
             .($o->held_at !== null ? ' <span class="rounded-full bg-(--color-badge-danger-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-danger-ink)" title="'.e((string) $o->hold_reason).'">'.e(__('commerce::order_hold.badge')).'</span>' : ''))],
    ];

    // ⭐ গ্যাপ ২৮ — অনেক অর্ডার একসাথে তৈরি বা হাতে দেওয়া; ⓘ চেকবক্স টেবিলের বাইরের ফর্মে (form="order-bulk"), সার্ভার প্রতিটা আবার দেখে
    $canBulk = auth()->user()?->can('commerce.order.manage') ?? false;
    if ($canBulk) {
        array_unshift($columns, ['key' => 'pick', 'label' => __('commerce::order_bulk.pick'), 'width' => '3rem',
            'render' => fn ($o) => (in_array($o->status->value, ['placed', 'ready'], true) && $o->held_at === null)
                ? new \Illuminate\Support\HtmlString('<label class="flex min-h-(--spacing-touch) items-center justify-center">'
                    .'<input type="checkbox" name="ids[]" value="'.e($o->public_id).'" form="order-bulk" class="size-4" data-order-pick>'
                    .'<span class="sr-only">'.e(__('commerce::order_bulk.pick').' '.($o->salesOrder?->document_no ?? '#'.$o->id)).'</span></label>')
                : '']);
    }
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.saved />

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
                    {{-- ⓘ অন্য শাখার মাল দেখে বিক্রি — "+"-এ কেবল দোকানের তালিকায়; ডিপো ধরনেও এখান থেকে, "+"-এর একই পাহারায় ([[CreateMenu::href()]]) --}}
                    @php($aisle = app(\App\Core\Support\CreateMenu::class)->href(auth()->user(), 'endless_aisle'))
                    @if ($aisle)
                        <x-ui.button tone="secondary" :href="$aisle" data-order-endless-aisle>{{ __('pos::menu.endless_aisle') }}</x-ui.button>
                    @endif
                    @can('commerce.order.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('commerce.order.create', $only ? ['fulfilment' => $only->value] : [])">
                            {{ __('commerce::order.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        {{-- ⭐ গ্যাপ ৫০ — আমার অর্ডার: খোঁজার সময়ও থাকে; মুছতে লিংক --}}
        @if ($mine ?? false)
            <input type="hidden" name="mine" value="1" form="list-form">
            <p class="border-b border-(--color-border) px-3 py-2 text-sm" data-mine-filter>
                {{ __('commerce::order_assign.filtered') }}
                · <a href="{{ request()->fullUrlWithoutQuery(['mine', 'page']) }}" class="underline">{{ __('commerce::order_assign.clear') }}</a>
            </p>
        @else
            <p class="border-b border-(--color-border) px-3 py-2 text-sm">
                <a href="{{ request()->fullUrlWithQuery(['mine' => 1, 'page' => null]) }}" class="underline" data-mine-link>{{ __('commerce::order_assign.mine') }}</a>
            </p>
        @endif
        {{-- ⭐ গ্যাপ ৪৪ — ট্যাগে ছাঁকা: খোঁজার সময়ও থাকে; মুছতে লিংক --}}
        @if ($tag ?? null)
            <input type="hidden" name="tag" value="{{ $tag }}" form="list-form">
            <p class="border-b border-(--color-border) px-3 py-2 text-sm" data-tag-filter>
                {{ __('commerce::order_tags.filtered', ['tag' => $tag]) }}
                · <a href="{{ request()->fullUrlWithoutQuery(['tag', 'page']) }}" class="underline">{{ __('commerce::order_tags.clear') }}</a>
            </p>
        @endif

        @if (session('bulk_failed'))
            <div role="alert" class="border-b border-(--color-border) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">
                <p class="font-semibold">{{ __('commerce::order_bulk.failed') }}</p>
                <ul class="mt-1 list-disc ps-5">
                    @foreach (session('bulk_failed') as $why)
                        <li>{{ $why }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- ⭐ গ্যাপ ২৮ — বাছাই করা অর্ডার একসাথে; ⓘ data-bulk-form = বাছলে তবেই বার ([[bulk-bar.js]]) --}}
        @if ($canBulk && $orders->getCollection()->contains(fn ($o) => (in_array($o->status->value, ['placed', 'ready'], true) && $o->held_at === null)))
            <form method="POST" action="{{ route('commerce.order.bulk') }}" id="order-bulk" data-bulk-form
                  data-count-label="{{ __('core.bulk.count') }}" data-all-label="{{ __('core.bulk.all') }}"
                  class="flex flex-wrap items-center gap-3 border-b border-(--color-border) px-3 py-2">
                @csrf
                <x-ui.button type="submit" name="action" value="ready" tone="secondary">{{ __('commerce::order_bulk.ready') }}</x-ui.button>
                <x-ui.button type="submit" name="action" value="hand_over" tone="secondary">{{ __('commerce::order_bulk.hand_over') }}</x-ui.button>
                {{-- ⭐ বাছাইগুলো একসাথে কুরিয়ারে (৩১ ডিসেম্বর ২০২৬) — জোন প্রতিটার এলাকা থেকে, COD সার্ভারের হিসাবে --}}
                @if (($importCouriers ?? []) !== [] && (auth()->user()?->can('commerce.shipment.manage') ?? false))
                    <span class="flex flex-wrap items-end gap-2" data-bulk-ship>
                        <x-ui.select name="courier_id" id="bulk-courier" :label="__('commerce::shipment.courier_label')" :options="$importCouriers" />
                        <x-ui.field name="weight_grams" id="bulk-weight" type="number" min="1" max="100000" :label="__('commerce::shipment.weight')" value="500" />
                        <x-ui.button type="submit" name="action" value="ship" tone="secondary">{{ __('commerce::order_bulk.ship', ['max' => \App\Modules\Commerce\Http\Controllers\OrderBulkController::MAX_SHIP]) }}</x-ui.button>
                    </span>
                @endif
                <span class="text-2xs text-(--color-ink-muted)">{{ __('commerce::order_bulk.hint', ['max' => \App\Modules\Commerce\Http\Controllers\OrderBulkController::MAX]) }}</span>
            </form>
        @endif

        {{-- ⭐ গ্যাপ ৭৫ — কুরিয়ারের পোর্টালে বুক করা পার্সেলের ট্র্যাকিং CSV: অর্ডার নম্বর, ট্র্যাকিং, (কনসাইনমেন্ট) --}}
        @if ($canBulk && ($importCouriers ?? []) !== [])
            <form method="POST" action="{{ route('commerce.order.tracking_import') }}" enctype="multipart/form-data" data-tracking-import
                  class="flex flex-wrap items-end gap-3 border-b border-(--color-border) px-3 py-2">
                @csrf
                <x-ui.select name="courier_id" :label="__('commerce::order_queue.courier')" :options="$importCouriers" required />
                <div class="text-sm"><span class="block">{{ __('commerce::order_queue.file') }}</span>
                    <x-ui.file-input name="file" accept=".csv,text/csv" required :aria-label="__('commerce::order_queue.file')" />
                </div>
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_queue.import') }}</x-ui.button>
                <span class="text-2xs text-(--color-ink-muted)">{{ __('commerce::order_queue.hint', ['max' => \App\Modules\Commerce\Http\Controllers\OrderTrackingImportController::MAX_ROWS]) }}</span>
            </form>
        @endif

        <x-ui.table
            :view-url="fn ($o) => route('commerce.order.show', $o)"
            :grand="$grand ?? []"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('commerce::order.none')"
            :rows="$orders"
            :grand="$grand ?? []"
            :columns="$columns" />

        <x-ui.list-totals :rows="$orders" :grand="$grand ?? []" :columns="$columns" />
        <x-ui.pager :rows="$orders" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
