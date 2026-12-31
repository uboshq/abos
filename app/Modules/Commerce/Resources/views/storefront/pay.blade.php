{{-- ⓘ পেমেন্ট লিংক — অর্ডার, অবস্থা, দাম-ভ্যাট-মোট (বিক্রয় আদেশ থেকে); টাকা নেওয়ার পথ D3-এ এখানে বসবে --}}
@extends('commerce::storefront.layout')

@section('page')
    @php($so = $order->salesOrder)
    @if (session('placed'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ __('commerce::checkout.placed') }}
        </div>
    @endif
    <x-ui.saved />

    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid grid-cols-3 gap-x-3 gap-y-1">
            <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.order') }}</dt>
            <dd class="col-span-2 font-semibold">{{ $so?->document_no }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.status') }}</dt>
            <dd class="col-span-2">{{ __('commerce::order.status.'.$order->status->value) }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.payment') }}</dt>
            <dd class="col-span-2">{{ __('commerce::order.payment_state.'.$order->payment_state) }}</dd>
            @if ($order->slot_date)
                {{-- ⭐ E4 --}}
                <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.slot') }}</dt>
                <dd class="col-span-2">{{ $order->slot_date->translatedFormat('D, d M Y') }} · {{ $order->slot_window }}</dd>
            @endif
            @if ($order->expected_on && $order->status->value !== 'cancelled')
                {{-- ⭐ গ্যাপ ৩৫ — আনুমানিক পৌঁছানো --}}
                <dt class="text-(--color-ink-muted)">{{ __('commerce::delivery_promise.label') }}</dt>
                <dd class="col-span-2" data-expected-on>{{ $order->expected_on->translatedFormat('D, d M Y') }}</dd>
            @endif
        </dl>
        @include('commerce::storefront.partials.gift-message')
        {{-- ⭐ গ্যাপ ৩২ — দোকান থেকে নেওয়ার কোড: কেবল তৈরি অবস্থায়, ক্রেতার নিজের লিংকে --}}
        @if ($order->status->value === 'ready' && app(\App\Modules\Commerce\Services\PickupCodes::class)->needed($order))
            <p class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-pickup-code>
                {{ __('commerce::pickup_code.show') }} <span class="font-mono text-lg font-semibold tracking-widest">{{ $order->pickup_code }}</span>
            </p>
        @endif
        {{-- ⭐ গ্যাপ ৩১ — পার্সেল কোথায় --}}
        @include('commerce::storefront.partials.parcel', ['parcels' => $parcels ?? collect()])
        {{-- ⭐ গ্যাপ ৪৬ — ক্রেতা নিজে ঠিকানা ঠিক করেন --}}
        @error('ship_address')
            <p role="alert" class="text-(--color-danger)">{{ $message }}</p>
        @enderror
        @if ($canFixAddress ?? false)
            @include('commerce::storefront.partials.address-fix', ['action' => route('commerce.pay.address', $order->pay_token)])
        @endif
        {{-- ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে বাতিল --}}
        @error('cancel')
            <p role="alert" class="text-(--color-danger)">{{ $message }}</p>
        @enderror
        @if ($canCancel ?? false)
            @include('commerce::storefront.partials.buyer-cancel', ['action' => route('commerce.pay.cancel', $order->pay_token)])
        @elseif ($cancelWhy ?? null)
            <p class="text-(--color-ink-muted)" data-cancel-why>{{ __('commerce::buyer_cancel.refuse.'.$cancelWhy) }}</p>
        @endif

        {{-- ⭐ E3 — কিটের আসল যোগফল, বিলের দামে (abos-64: পাতার দাম আন্দাজ, চূড়ান্ত এখানে) --}}
        @if (! empty($order->kits))
            @php($rates = collect($so?->lines ?? [])->mapWithKeys(fn ($l) => [(int) $l->product_id => (string) $l->rate]))
            <ul class="text-sm">
                @foreach ($order->kits as $kit)
                    <li>{{ __('commerce::bundle.billed', ['name' => $kit['name'], 'n' => $kit['qty'],
                        'sum' => $shop->currency.' '.\App\Core\Support\Money::format(collect($kit['parts'])->reduce(fn ($c, $q, $pid) => bcadd($c, bcmul(bcmul((string) $q, (string) $kit['qty'], 4), $rates[(int) $pid] ?? '0', 4), 4), '0'), 2)]) }}</li>
                @endforeach
            </ul>
        @endif

        <table class="ui-list">
            <tbody class="divide-y divide-(--color-border)">
                @foreach ($so?->lines ?? [] as $line)
                    <tr>
                        <td>{{ app()->getLocale() === 'bn' && filled($line->product?->name_bn) ? $line->product->name_bn : $line->product?->name_en }}@if ($line->narration)<br><span class="text-xs text-(--color-ink-muted)">{{ $line->narration }}</span>@endif</td>
                        {{-- ⓘ ভ্যাটসহ দোকানে এককের দাম যা দোকানে দেখানো হয়েছিল (সারির মোট ÷ পরিমাণ) --}}
                        <td class="text-end tabular-nums">{{ rtrim(rtrim((string) $line->ordered_qty, '0'), '.') }} × {{ \App\Core\Support\Money::format($shop->showsVatInside() && bccomp(\App\Core\Support\Money::of($line->ordered_qty), '0', 4) === 1 ? bcdiv(\App\Core\Support\Money::of($line->amount), \App\Core\Support\Money::of($line->ordered_qty), 6) : $line->rate, 2) }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($line->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-(--color-border)">
                @unless ($shop->showsVatInside())
                    <tr><td colspan="2" class="text-end text-(--color-ink-muted)">{{ __('commerce::checkout.subtotal') }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($so?->subtotal, 2) }}</td></tr>
                    <tr><td colspan="2" class="text-end text-(--color-ink-muted)">{{ __('commerce::checkout.vat') }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($so?->tax, 2) }}</td></tr>
                @endunless
                {{-- ⭐ D4 — জোনের ডেলিভারি চার্জ, অর্ডার নেওয়ার সময়ের --}}
                @if ($order->free_delivery_rule_id)
                    {{-- ⭐ ফ্রি ডেলিভারি — নিয়মে ছাড়া চার্জ --}}
                    <tr data-free-delivery><td colspan="2" class="text-end text-(--color-ink-muted)">{{ __('commerce::free_delivery.line', ['code' => 'FD-'.$order->free_delivery_rule_id]) }}</td><td class="text-end tabular-nums">0.00</td></tr>
                @endif
                @if (bccomp(\App\Core\Support\Money::of($order->delivery_charge), '0', 4) === 1)
                    <tr><td colspan="2" class="text-end text-(--color-ink-muted)">{{ __('commerce::checkout.delivery_charge') }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($order->delivery_charge, 2) }}</td></tr>
                @endif
                @if (bccomp(\App\Core\Support\Money::of($order->coupon_discount), '0', 4) === 1)
                    <tr data-coupon-line><td colspan="2" class="text-end text-(--color-ink-muted)">{{ __('commerce::coupon.line', ['code' => $order->coupon_code, 'amount' => \App\Core\Support\Money::format($order->coupon_discount, 2)]) }}</td><td class="text-end tabular-nums">−{{ \App\Core\Support\Money::format($order->coupon_discount, 2) }}</td></tr>
                @endif
                <tr><td colspan="2" class="text-end font-semibold">{{ __('commerce::checkout.total') }}</td><td class="text-end font-semibold tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format(bcsub(bcadd(\App\Core\Support\Money::of($so?->total), \App\Core\Support\Money::of($order->delivery_charge), 4), \App\Core\Support\Money::of($order->coupon_discount), 4), 2) }}</td></tr>
                {{-- ⭐ ভ্যাটসহ দোকানে মোটের নিচে "এর মধ্যে ভ্যাট" --}}
                @if ($shop->showsVatInside() && bccomp(\App\Core\Support\Money::of($so?->tax), '0', 4) === 1)
                    <tr><td colspan="2" class="text-end text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_of_which') }}</td><td class="text-end text-xs tabular-nums text-(--color-ink-muted)">{{ \App\Core\Support\Money::format($so?->tax, 2) }}</td></tr>
                @endif
                {{-- ⭐ D5ঘ — কার্ডে দেওয়া (কার্ডের শেষ চার অঙ্ক) --}}
                @foreach ($giftRows as $g)
                    <tr><td colspan="2" class="text-end text-(--color-ink-muted)">{{ __('commerce::payment.gift_line', ['last' => substr((string) $g->card?->code, -4)]) }}@if ($g->restore_move_id) · {{ __('commerce::payment.gift_restored') }}@endif</td><td class="text-end tabular-nums">−{{ \App\Core\Support\Money::format($g->amount, 2) }}</td></tr>
                @endforeach
            </tfoot>
        </table>

        @if (($waiting ?? false) && $order->payment_state === 'unpaid')
            <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-(--color-badge-warning-ink)" data-payment-waiting>{{ __('commerce::payment.waiting') }}</p>
        @endif
        @if ($order->status->isOpen() && $order->payment_state === 'unpaid')
            <div class="space-y-2 border-t border-(--color-border) pt-3">
                <p class="font-medium">{{ __('commerce::checkout.pay_how') }}</p>
                {{-- ⓘ D3 — অনলাইনে; অঙ্ক সার্ভারের হিসাবে, ফর্মে কোনো অঙ্ক নেই --}}
                @if ($gateways !== [])
                    <p>{{ __('commerce::payment.pay_now', ['amount' => $shop->currency.' '.\App\Core\Support\Money::format($due, 2)]) }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($gateways as $gateway)
                            <form method="POST" action="{{ route('commerce.pay.start', [$order->pay_token, $gateway]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="primary">{{ __('commerce::payment.gateway.'.$gateway) }}</x-ui.button>
                            </form>
                        @endforeach
                    </div>
                    <p class="text-(--color-ink-muted)">{{ __('commerce::payment.or') }}</p>
                @endif
                <p>{{ $order->fulfilment->needsAddress() ? __('commerce::checkout.cod') : __('commerce::checkout.pay_at_shop') }}</p>
            </div>
        @endif
        {{-- ⭐ D5ঘ — গিফট কার্ড বা স্টোর ক্রেডিট দিয়ে (কাউন্টারের কার্ডই); অঙ্ক না দিলে বাকি বা ব্যালান্সের কম যেটা --}}
        @if ($giftOn && $order->status->isOpen() && bccomp(\App\Core\Support\Money::of($due), '0', 4) === 1)
            <form method="POST" action="{{ route('commerce.pay.gift', $order->pay_token) }}" class="grid gap-2 border-t border-(--color-border) pt-3 sm:grid-cols-3">
                @csrf
                <x-ui.field name="gift_card[code]" error-key="gift_card.code" :label="__('commerce::payment.gift_code')" maxlength="24" required autocomplete="off" spellcheck="false" inputmode="numeric" />
                <x-ui.field name="gift_card[pin]" error-key="gift_card.pin" type="password" :label="__('commerce::payment.gift_pin')" :hint="__('commerce::payment.gift_pin_hint')" maxlength="12" autocomplete="off" inputmode="numeric" />
                <x-ui.field name="gift_card[amount]" error-key="gift_card.amount" type="number" numeric :label="__('commerce::payment.gift_amount')" :hint="__('commerce::payment.gift_amount_hint', ['due' => \App\Core\Support\Money::format($due, 2)])" />
                <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.gift_use') }}</x-ui.button></div>
            </form>
        @endif
        @include('commerce::storefront.partials.return')
        <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.keep_link') }}</p>
    </section>
@endsection
