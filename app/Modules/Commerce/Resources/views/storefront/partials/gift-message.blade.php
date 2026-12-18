{{-- ⭐ E7 — উপহার হলে ক্রেতার পাতায় শুধু বার্তা ([[GiftOptions]]) --}}
@if ($order->is_gift && filled($order->gift_message))
    <div class="rounded-(--radius-field) border border-(--color-border) p-3">
        <p class="text-xs text-(--color-ink-muted)">🎁 {{ __('commerce::gift.message') }}</p>
        <p class="whitespace-pre-line">{{ $order->gift_message }}</p>
    </div>
@endif
