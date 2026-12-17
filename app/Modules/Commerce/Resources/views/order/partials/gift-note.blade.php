{{-- ⭐ E7 — উপহার: 🎁, বার্তা, মোড়ক আর দাম ছাড়া রসিদ ([[GiftOptions]], [[GiftReceiptController]]) --}}
@if ($order->is_gift)
    <dt class="text-(--color-ink-muted)">🎁 {{ __('commerce::gift.title') }}</dt>
    <dd class="col-span-2 space-y-1">
        @if (filled($order->gift_message))
            <p class="whitespace-pre-line">{{ $order->gift_message }}</p>
        @endif
        <p class="text-xs text-(--color-ink-muted)">{{ $order->gift_wrap ? __('commerce::gift.wrapped') : __('commerce::gift.not_wrapped') }}</p>
        <a class="text-sm underline" href="{{ route('commerce.order.gift_receipt', $order) }}" target="_blank" rel="noopener">{{ __('commerce::gift.print_receipt') }}</a>
    </dd>
@endif
