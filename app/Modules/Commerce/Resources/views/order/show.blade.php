{{--
    ⭐ একটা অনলাইন অর্ডার — ডিজিটাল কমার্স D2 (18 Dec 2026)।
    ⓘ বাঁয়ে পণ্য (বিক্রয় আদেশের সারি), ডানে পৌঁছানো, ঝুঁকি আর ধাপের বোতাম।
    ⛔ চালান, বিল আর টাকা বিক্রয় আদেশ থেকে — এখানে কেবল দোকানের ধাপ (তৈরি → হাতে দেওয়া, বা বাতিল)।
--}}
@php
    $so = $order->salesOrder;
    $canManage = auth()->user()?->can('commerce.order.manage') ?? false;
    $canRefund = auth()->user()?->can('commerce.payment.refund') ?? false;
    $status = $order->status->value;
    $tone = [
        'placed' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
        'ready' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'handed_over' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'cancelled' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $risky = $order->risk_score >= \App\Modules\Commerce\Services\OnlineOrders::RISKY_FROM;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $so?->document_no ?? '#'.$order->id }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :more="array_values(array_filter([
                ($canManage ?? false) && ($status ?? null) === 'placed' ? ['label' => __('commerce::order_edit.open'), 'url' => route('commerce.order.edit_lines', $order), 'icon' => 'edit'] : null,
                /* ছাপার কাগজটা উপহারের রসিদ — উপহার নয় এমন অর্ডারে ৪০৪ দিত (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬) */ $order->is_gift ? ['label' => __('core.row_menu.print'), 'url' => route('commerce.order.gift_receipt', $order), 'icon' => 'printer', 'blank' => true] : null,
                auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index')
                    ? ['label' => __('core.row_menu.history'), 'url' => route('governance.audit.index', ['q' => $so?->document_no ?? '#'.$order->id, 'module' => 'commerce']), 'icon' => 'clock'] : null,
            ]))"
            :title="($so?->document_no ?? '#'.$order->id).' · '.__('commerce::order.fulfilment.'.$order->fulfilment->value)" />
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
                {{ session('saved') }}
            </div>
        @endif

        @if (session('warning'))
            <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ session('warning') }}</p>
        @endif

        {{-- ⭐ চালান বাকি — মাল খাতায় নামে চালানে, Sales-এর পর্দায় আদেশ ধরে ([[OnlineOrder::challanPending()]], CO 20 Dec 2026) --}}
        @if ($order->challanPending())
            <p role="status" data-order-challan-pending class="flex flex-wrap items-center gap-2 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">
                <span>{{ __('commerce::order.challan_pending') }}</span>
                @if ($so !== null && auth()->user()?->can('sales.challan.create') && \Illuminate\Support\Facades\Route::has('sales.challan.create'))
                    <a data-order-make-challan class="font-semibold text-(--color-link) underline-offset-2 hover:underline" href="{{ route('sales.challan.create', ['sales_order_id' => $so->id]) }}">{{ __('commerce::order.make_challan') }}</a>
                @endif
            </p>
        @endif

        <x-ui.errors />

        <div class="grid gap-4 lg:grid-cols-3">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:col-span-2">
                <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::order.section.lines') }}</h2>
                <table class="ui-lines w-full">
                    <thead>
                        <tr class="border-b border-(--color-border) text-start text-xs text-(--color-ink-muted)">
                            <th scope="col" class="text-start">{{ __('commerce::order.field.product') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::order.field.qty') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::order.field.rate') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::order.field.amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($so?->lines ?? [] as $line)
                            <tr class="border-b border-(--color-border)">
                                <td>{{ $line->product?->code }} · {{ $line->product?->name_en }}</td>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $line->ordered_qty) }}</td>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $line->rate) }}</td>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $line->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        @if ($order->free_delivery_rule_id)
                            {{-- ⭐ ফ্রি ডেলিভারি — কোন নিয়মে, কত চার্জ ছাড়া (অডিটেও) --}}
                            <tr data-free-delivery>
                                <th scope="row" colspan="3" class="text-end font-normal">{{ __('commerce::free_delivery.line', ['code' => 'FD-'.$order->free_delivery_rule_id]) }}</th>
                                <td class="text-end tabular-nums">−{{ \App\Core\Support\Money::format((string) $order->delivery_waived) }}</td>
                            </tr>
                        @endif
                        {{-- ⭐ D4 — জোনের ডেলিভারি চার্জ; বিলে প্রথম বিলের "ভাড়া" ঘরে বসে --}}
                        @if (bccomp(\App\Core\Support\Money::of($order->delivery_charge), '0', 4) > 0)
                            <tr>
                                <th scope="row" colspan="3" class="text-end font-normal">{{ __('commerce::checkout.delivery_charge') }}</th>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $order->delivery_charge) }}</td>
                            </tr>
                        @endif
                        {{-- ⭐ গ্যাপ ৭১ — খরচ করা পয়েন্ট (টাকাটা উপরের সারিগুলোর ছাড়ে আছে — কেবল জানানো) --}}
                        @if (bccomp(\App\Core\Support\Money::of($order->points_used), '0', 4) > 0)
                            <tr data-points-line>
                                <th scope="row" colspan="4" class="text-end font-normal text-(--color-ink-muted)">{{ __('commerce::points.line', ['points' => \App\Core\Support\Money::format((string) $order->points_used, 0), 'worth' => \App\Core\Support\Money::format((string) $order->points_discount)]) }}</th>
                            </tr>
                        @endif
                        {{-- ⭐ গ্যাপ ৭০ — চেকআউটের কুপন --}}
                        @if (bccomp(\App\Core\Support\Money::of($order->coupon_discount), '0', 4) > 0)
                            <tr data-coupon-line>
                                <th scope="row" colspan="3" class="text-end font-normal">{{ __('commerce::coupon.line', ['code' => $order->coupon_code, 'amount' => \App\Core\Support\Money::format((string) $order->coupon_discount)]) }}</th>
                                <td class="text-end tabular-nums">−{{ \App\Core\Support\Money::format((string) $order->coupon_discount) }}</td>
                            </tr>
                        @endif
                        <tr>
                            <th scope="row" colspan="3" class="text-end">{{ __('commerce::order.field.total') }}</th>
                            <td class="text-end font-semibold tabular-nums">{{ \App\Core\Support\Money::format(bcsub(bcadd((string) ($so?->total ?? '0'), (string) $order->delivery_charge, 4), \App\Core\Support\Money::of($order->coupon_discount), 4)) }}</td>
                        </tr>
                    </tfoot>
                </table>
                <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('commerce::order.sales_order_hint') }}</p>
                @if ($so && Route::has('sales.order.show'))
                    @can('sales.order.view')
                        <div class="mt-2">
                            <x-ui.button tone="secondary" :href="route('sales.order.show', $so)">{{ __('commerce::order.open_sales_order') }}</x-ui.button>
                        </div>
                    @endcan
                @endif
            </section>

            <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <h2 class="text-sm font-semibold">{{ __('commerce::order.section.steps') }}</h2>
                <p>
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone[$status] }}">{{ __('commerce::order.status.'.$status) }}</span>
                </p>
                <dl class="grid grid-cols-3 gap-x-3 gap-y-1">
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.shop') }}</dt>
                    <dd class="col-span-2">{{ $order->storefront?->code }} · {{ $order->storefront?->name() }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.customer') }}</dt>
                    <dd class="col-span-2">{{ $order->customer?->code }} · {{ $order->customer?->nameWithPoint() }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.channel') }}</dt>
                    <dd class="col-span-2">{{ __('commerce::order.channel.'.$order->channel) }}@if ($order->source) · {{ __('commerce::social.source.'.$order->source) }}@endif</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.warehouse') }}</dt>
                    <dd class="col-span-2">{{ $order->warehouse?->code }} · {{ $order->warehouse?->name_en }}</dd>
                    @if ($order->fulfilment->needsAddress())
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.ship_name') }}</dt>
                        <dd class="col-span-2">{{ $order->ship_name ?: '—' }}</dd>
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.ship_phone') }}</dt>
                        <dd class="col-span-2">{{ $order->ship_phone ?: '—' }}</dd>
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.ship_address') }}</dt>
                        <dd class="col-span-2">{{ $order->ship_address }}{{ $order->ship_area ? ', '.$order->ship_area : '' }}</dd>
                        @if ($order->hub_id)
                            {{-- ⭐ D7 — হাবের অর্ডার --}}
                            <dt class="text-(--color-ink-muted)">{{ __('commerce::quick.hub') }}</dt>
                            <dd class="col-span-2">{{ __('commerce::quick.order_hub', ['hub' => $order->hub?->name, 'time' => $order->promised_at?->format('H:i') ?? '—']) }}</dd>
                        @endif
                    @else
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.pickup_branch') }}</dt>
                        <dd class="col-span-2">{{ $order->pickupBranch?->code }} · {{ $order->pickupBranch?->name_en }}</dd>
                    @endif
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.risk') }}</dt>
                    <dd class="col-span-2 {{ $risky ? 'font-semibold text-(--color-badge-danger-ink)' : '' }}">
                        {{ $order->risk_score }}
                        @if ($order->risk_reasons)
                            — {{ collect($order->risk_reasons)->map(fn ($r) => __('commerce::order.risk_reason.'.$r))->join(', ') }}
                        @endif
                        {{-- ⭐ গ্যাপ ৬১ — এই ফোনে আগের ফেরত পার্সেল --}}
                        <span class="block text-sm @if (($returnedParcels ?? 0) > 0) font-semibold text-(--color-badge-danger-ink) @else text-(--color-ink-muted) @endif" data-returned-parcels="{{ $returnedParcels ?? 0 }}">
                            {{ __('commerce::cod_check.returned', ['n' => $returnedParcels ?? 0]) }}
                        </span>
                    </dd>
                    @if ($order->slot_date)
                        {{-- ⭐ E4 — ক্রেতার বাছা সময় --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.slot') }}</dt>
                        <dd class="col-span-2">{{ $order->slot_date->translatedFormat('D, d M Y') }} · {{ $order->slot_window }}</dd>
                    @endif
                    @if ($order->terms_accepted_at)
                        {{-- ⭐ গ্যাপ ৪০ — ক্রেতার শর্তে সম্মতি --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::terms.accepted') }}</dt>
                        <dd class="col-span-2" data-terms-accepted>{{ $order->terms_accepted_at->format('d M Y H:i') }} · /{{ $order->terms_slug }}</dd>
                    @endif
                    @if ($order->expected_on)
                        {{-- ⭐ গ্যাপ ৩৫ — ক্রেতাকে বলা দিন; পেরোলে লাল --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::delivery_promise.label') }}</dt>
                        <dd class="col-span-2" data-expected-on>{{ $order->expected_on->translatedFormat('D, d M Y') }}
                            @if (app(\App\Modules\Commerce\Services\DeliveryPromise::class)->late($order))
                                <x-ui.badge tone="danger">{{ __('commerce::delivery_promise.late') }}</x-ui.badge>
                            @endif
                        </dd>
                    @endif
                    @if ($order->coupon_code)
                        {{-- ⭐ E6 — কার্টের শেষ ধাপে পাঠানো অনুমোদিত কুপন; বিলে খাটানো হয় --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.coupon') }}</dt>
                        <dd class="col-span-2"><span class="font-mono">{{ $order->coupon_code }}</span> · {{ __('commerce::order.coupon_at_bill') }}</dd>
                    @endif
                    @if ($order->shown_currency)
                        {{-- ⭐ D6 মাল্টি-কারেন্সি — ক্রেতা কোন মুদ্রায় দেখেছিলেন (বিল টাকায়) --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.shown_currency') }}</dt>
                        <dd class="col-span-2">{{ $order->shown_currency }} · 1 = {{ rtrim(rtrim(\App\Core\Support\Money::round($order->shown_rate, 6), '0'), '.') }} {{ $order->storefront?->currency }}</dd>
                    @endif
                    @include('commerce::order.partials.gift-note')
                    @if (filled($order->buyer_bin))
                        {{-- ⭐ ক্রেতার BIN --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.buyer_bin') }}</dt>
                        <dd class="col-span-2 tabular-nums" data-order-bin>{{ $order->buyer_bin }}</dd>
                    @endif
                    @if ($order->assignee)
                        {{-- ⭐ গ্যাপ ৫০ — যে কর্মীকে দেওয়া --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order_assign.shown') }}</dt>
                        <dd class="col-span-2" data-assignee>{{ $order->assignee->name }}</dd>
                    @endif
                    @if (! empty($order->tags))
                        {{-- ⭐ D6 Flow — নিয়মের বসানো ট্যাগ --}}
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::flow.tags') }}</dt>
                        <dd class="col-span-2">
                            {{-- ⭐ গ্যাপ ৪৪ — ট্যাগে চাপলে সেই ট্যাগের অর্ডারের তালিকা --}}
                            @foreach ($order->tags as $t)
                                <a href="{{ route('commerce.order.index', ['tag' => $t]) }}" class="underline">{{ $t }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </dd>
                    @endif
                    @if ($order->note)
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.field.note') }}</dt>
                        <dd class="col-span-2">{{ $order->note }}</dd>
                    @endif
                    @if ($order->cancel_reason)
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::order.cancel_reason') }}</dt>
                        <dd class="col-span-2">{{ $order->cancel_reason }}</dd>
                    @endif
                </dl>

                {{-- ⓘ পেমেন্ট লিংক — ক্রেতাকে SMS বা চ্যাটে পাঠানোর ঠিকানা; টাকা নেওয়ার পথ D3-এ এখানেই বসবে --}}
                @if ($order->status->isOpen())
                    <div class="space-y-1 border-t border-(--color-border) pt-3">
                        <p class="text-(--color-ink-muted)">{{ __('commerce::order.pay_link') }} · {{ __('commerce::order.payment_state.'.$order->payment_state) }} · {{ __('commerce::order.pay_mode.'.($order->pay_mode ?? 'cod')) }}@if ($order->buyer_ref) · {{ __('commerce::order.field.buyer_ref') }}: {{ $order->buyer_ref }}@endif</p>
                        @if ($payLink)
                            <x-ui.field cell readonly name="pay_link_copy" :label="__('commerce::order.pay_link')" :value="$payLink" class="font-mono text-xs" />
                        @elseif ($canManage)
                            <form method="POST" action="{{ route('commerce.order.pay_link', $order) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::order.make_pay_link') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif

                {{-- ⭐ D3 — অনলাইনের টাকা: গেটওয়ের নম্বর (মিলানোর জন্য) আর খাতার রসিদ; খাতায় না উঠলে আবার তোলা --}}
                @if ($payments->isNotEmpty())
                    <div class="space-y-1 border-t border-(--color-border) pt-3">
                        <p class="font-medium">{{ __('commerce::payment.title') }}</p>
                        <ul class="divide-y divide-(--color-border)">
                            @foreach ($payments as $p)
                                <li class="py-1">
                                    {{ __('commerce::payment.gateway.'.$p->gateway) }} · <span class="tabular-nums">{{ \App\Core\Support\Money::format($p->amount, 2) }}</span>
                                    · {{ __('commerce::payment.status.'.$p->status->value) }}
                                    @if ($p->gateway_ref) · <span class="font-mono text-xs">{{ $p->gateway_ref }}</span>@endif
                                    @if ($p->receipt_voucher_id)
                                        · {{ __('commerce::payment.in_books') }}
                                    @elseif ($p->status->value === 'paid' && $canManage)
                                        <form method="POST" action="{{ route('commerce.payment.book', $p) }}" class="mt-1">
                                            @csrf
                                            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.book') }}</x-ui.button>
                                        </form>
                                    @endif
                                    {{-- ⭐ গ্যাপ ৬৮ — গেটওয়ের ফি আর হাতে আসার কথা (settlement মিলানোর জন্য) --}}
                                    @if ($p->gateway_fee !== null)
                                        <span class="block text-xs text-(--color-ink-muted)" data-gateway-fee>{{ __('commerce::payment.fee_line', [
                                            'fee' => \App\Core\Support\Money::format($p->gateway_fee, 2),
                                            'net' => \App\Core\Support\Money::format(bcsub(\App\Core\Support\Money::of($p->amount), \App\Core\Support\Money::of($p->gateway_fee), 4), 2),
                                            'from' => __('commerce::payment.fee_from.'.$p->gateway_fee_from),
                                        ]) }}</span>
                                    @endif
                                    @if ($p->failed_reason)
                                        <span class="block text-xs text-(--color-ink-muted)">{{ $p->failed_reason }}</span>
                                    @endif
                                    @if ($p->overpaid !== null && bccomp(\App\Core\Support\Money::of($p->overpaid), '0', 4) > 0)
                                        <span class="block text-xs text-(--color-badge-warning-ink)" data-overpaid>{{ __('commerce::payment.overpaid', ['amount' => \App\Core\Support\Money::format($p->overpaid, 2)]) }}</span>
                                    @endif
                                    @if (bccomp(\App\Core\Support\Money::of($p->refunded_amount), '0', 4) > 0)
                                        <span class="block text-xs">{{ __('commerce::payment.refunded_so_far', ['amount' => \App\Core\Support\Money::format($p->refunded_amount, 2), 'ref' => $p->refund_ref]) }}</span>
                                    @endif
                                    @foreach ($p->refunds->whereIn('status', ['pending', 'awaiting_ref', 'sending']) as $r)
                                        <span class="block text-xs text-(--color-badge-warning-ink)">
                                            {{ $r->status === 'sending' ? __('commerce::payment.refund_sending', ['amount' => \App\Core\Support\Money::format($r->amount, 2)]) : ($r->status === 'pending' ? __('commerce::payment.refund_waiting', ['amount' => \App\Core\Support\Money::format($r->amount, 2)]) : __('commerce::payment.refund_awaiting_ref', ['amount' => \App\Core\Support\Money::format($r->amount, 2)])) }}
                                        </span>
                                        @if ($r->status === 'awaiting_ref' && $canRefund)
                                            <form method="POST" action="{{ route('commerce.refund.ref', $r) }}" class="mt-1 flex flex-wrap items-end gap-2">
                                                @csrf
                                                <x-ui.field name="refund_ref" :label="__('commerce::payment.refund_ref')" required maxlength="120" />
                                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.save_ref') }}</x-ui.button>
                                            </form>
                                        @endif
                                    @endforeach
                                    @if ($p->status->value === 'paid' && $canRefund)
                                        <form method="POST" action="{{ route('commerce.payment.refund', $p) }}" class="mt-2 grid gap-2 sm:grid-cols-2">
                                            @csrf
                                            <x-ui.field name="amount" type="number" step="0.01" min="0.01" inputmode="decimal" :label="__('commerce::payment.refund_amount')"
                                                        :value="\App\Core\Support\Money::round(bcsub(\App\Core\Support\Money::of($p->amount), \App\Core\Support\Money::of($p->refunded_amount), 4), 2)" required />
                                            <x-ui.field name="reason" :label="__('commerce::payment.refund_reason')" required maxlength="255" />
                                            <x-ui.field name="refund_ref" :label="__('commerce::payment.refund_ref')" :hint="__('commerce::payment.refund_ref_hint')" maxlength="120" />
                                            <div class="flex items-end">
                                                <x-ui.button type="submit" tone="danger">{{ __('commerce::payment.refund') }}</x-ui.button>
                                            </div>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($canManage && $order->status->isOpen())
                    {{-- ⓘ গ্যাপ ২৯ — আটকানো থাকলে এগোনোর বোতাম নেই (সার্ভারও ফেরায়); বাতিল থাকে --}}
                    @if ($order->held_at === null)
                    <div class="flex flex-wrap gap-2 border-t border-(--color-border) pt-3">
                        @if ($status === 'placed')
                            <form method="POST" action="{{ route('commerce.order.ready', $order) }}">
                                @csrf
                                <x-ui.button type="submit" tone="primary">{{ __('commerce::order.action.ready') }}</x-ui.button>
                            </form>
                            {{-- ⭐ গ্যাপ ১২ — পাঠানোর আগে পরিমাণ কমানো --}}
                            <x-ui.button tone="secondary" :href="route('commerce.order.edit_lines', $order)">{{ __('commerce::order_edit.open') }}</x-ui.button>
                        @else
                            <form method="POST" action="{{ route('commerce.order.hand_over', $order) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                {{-- ⭐ গ্যাপ ৩২ — নেওয়ার কোড লাগলে ক্রেতার মুখ থেকে; কোডটা এখানে দেখায় না --}}
                                @if (app(\App\Modules\Commerce\Services\PickupCodes::class)->needed($order))
                                    <x-ui.field name="pickup_code" :label="__('commerce::pickup_code.ask')" required inputmode="numeric" maxlength="6" autocomplete="off" />
                                @endif
                                <x-ui.button type="submit" tone="primary">{{ __('commerce::order.action.hand_over') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                    @endif
                    <form method="POST" action="{{ route('commerce.order.cancel', $order) }}" class="space-y-2 border-t border-(--color-border) pt-3">
                        @csrf
                        <x-ui.field name="reason" :label="__('commerce::order.cancel_reason')" required maxlength="255" />
                        <x-ui.button type="submit" tone="danger">{{ __('commerce::order.action.cancel') }}</x-ui.button>
                    </form>
                @endif

                @include('commerce::order.partials.hold')
                @include('commerce::order.partials.tags')
                @include('commerce::order.partials.assign')
                @include('commerce::order.partials.shipment')
                @include('commerce::order.partials.return')
                @include('commerce::order.partials.gift')
                @include('commerce::order.partials.notes')
                @include('commerce::order.partials.timeline')
            </section>
        </div>
    </div>
</x-layouts.app>
