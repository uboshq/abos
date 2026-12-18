{{--
    ⭐ গ্যাপ ২৯ — অর্ডার আটকে রাখা ([[OrderHolds]])। ⓘ আটকানো থাকলে তৈরি, হাতে দেওয়া আর কুরিয়ার বুক হয় না; বাতিল চলে।
    ⓘ ক্রেতা এটা দেখেন না — তাঁর পাতায় অর্ডার "প্রক্রিয়াধীন"ই থাকে।
--}}
@if ($order->held_at !== null)
    <div role="status" class="space-y-2 border-t border-(--color-border) pt-3">
        <p class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">
            <span class="font-semibold">{{ __('commerce::order_hold.is_held') }}</span>
            {{ $order->hold_reason }}
            <span class="block text-2xs">{{ __('commerce::order_hold.since', ['when' => $order->held_at->format('d M Y H:i')]) }}</span>
        </p>
        @if ($canManage)
            <form method="POST" action="{{ route('commerce.order.release', $order) }}">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_hold.release') }}</x-ui.button>
            </form>
        @endif
    </div>
@elseif ($canManage && $order->status->isOpen())
    <form method="POST" action="{{ route('commerce.order.hold', $order) }}" class="space-y-2 border-t border-(--color-border) pt-3">
        @csrf
        <x-ui.field name="hold_reason" :label="__('commerce::order_hold.reason')" required maxlength="255" />
        <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_hold.hold') }}</x-ui.button>
    </form>
@endif
