{{-- ⓘ পেমেন্ট লিংক — অর্ডার, অবস্থা, দাম-ভ্যাট-মোট (বিক্রয় আদেশ থেকে); টাকা নেওয়ার পথ D3-এ এখানে বসবে --}}
@extends('commerce::storefront.layout')

@section('page')
    @php($so = $order->salesOrder)
    @if (session('placed'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ __('commerce::checkout.placed') }}
        </div>
    @endif

    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid grid-cols-3 gap-x-3 gap-y-1">
            <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.order') }}</dt>
            <dd class="col-span-2 font-semibold">{{ $so?->document_no }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.status') }}</dt>
            <dd class="col-span-2">{{ __('commerce::order.status.'.$order->status->value) }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('commerce::checkout.payment') }}</dt>
            <dd class="col-span-2">{{ __('commerce::order.payment_state.'.$order->payment_state) }}</dd>
        </dl>

        <table class="w-full">
            <tbody class="divide-y divide-(--color-border)">
                @foreach ($so?->lines ?? [] as $line)
                    <tr>
                        <td class="py-1">{{ app()->getLocale() === 'bn' && filled($line->product?->name_bn) ? $line->product->name_bn : $line->product?->name_en }}</td>
                        <td class="py-1 text-end tabular-nums">{{ rtrim(rtrim((string) $line->ordered_qty, '0'), '.') }} × {{ number_format((float) $line->rate, 2) }}</td>
                        <td class="py-1 text-end tabular-nums">{{ number_format((float) $line->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-(--color-border)">
                <tr><td colspan="2" class="py-1 text-end text-(--color-ink-muted)">{{ __('commerce::checkout.subtotal') }}</td><td class="py-1 text-end tabular-nums">{{ number_format((float) $so?->subtotal, 2) }}</td></tr>
                <tr><td colspan="2" class="py-1 text-end text-(--color-ink-muted)">{{ __('commerce::checkout.vat') }}</td><td class="py-1 text-end tabular-nums">{{ number_format((float) $so?->tax, 2) }}</td></tr>
                {{-- ⭐ D4 — জোনের ডেলিভারি চার্জ, অর্ডার নেওয়ার সময়ের --}}
                @if ((float) $order->delivery_charge > 0)
                    <tr><td colspan="2" class="py-1 text-end text-(--color-ink-muted)">{{ __('commerce::checkout.delivery_charge') }}</td><td class="py-1 text-end tabular-nums">{{ number_format((float) $order->delivery_charge, 2) }}</td></tr>
                @endif
                <tr><td colspan="2" class="py-1 text-end font-semibold">{{ __('commerce::checkout.total') }}</td><td class="py-1 text-end font-semibold tabular-nums">{{ $shop->currency }} {{ number_format((float) $so?->total + (float) $order->delivery_charge, 2) }}</td></tr>
            </tfoot>
        </table>

        @if ($order->status->isOpen() && $order->payment_state === 'unpaid')
            <div class="space-y-2 border-t border-(--color-border) pt-3">
                <p class="font-medium">{{ __('commerce::checkout.pay_how') }}</p>
                {{-- ⓘ D3 — অনলাইনে; অঙ্ক সার্ভারের হিসাবে, ফর্মে কোনো অঙ্ক নেই --}}
                @if ($gateways !== [])
                    <p>{{ __('commerce::payment.pay_now', ['amount' => $shop->currency.' '.number_format((float) $due, 2)]) }}</p>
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
        @include('commerce::storefront.partials.return')
        <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.keep_link') }}</p>
    </section>
@endsection
