{{-- ⭐ D5ঘ (23 Dec 2026) — অর্ডারে গিফট কার্ড / স্টোর ক্রেডিটে দেওয়া; বাতিল অর্ডারে কার্ডে ফেরত ([[OrderGiftCards::restore()]]) --}}
@php($giftRows = \App\Modules\Commerce\Models\OrderGiftCard::query()->with('card:id,code,kind')->where('online_order_id', $order->id)->orderBy('id')->get())
@if ($giftRows->isNotEmpty())
    <div class="space-y-2 border-t border-(--color-border) pt-3">
        <h3 class="text-sm font-semibold">{{ __('commerce::payment.gift_title') }}</h3>
        @foreach ($giftRows as $g)
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                <p>
                    {{ $g->card?->code }} · {{ __('pos::gift.kind.'.($g->card?->kind ?? 'gift')) }} · <span class="tabular-nums">{{ \App\Core\Support\Money::format($g->amount, 2) }}</span>
                    @if ($g->restore_move_id) · {{ __('commerce::payment.gift_restored') }}@endif
                </p>
                @if ($g->restore_move_id === null && $order->status->value === 'cancelled' && (auth()->user()?->can('commerce.payment.refund') ?? false))
                    <form method="POST" action="{{ route('commerce.order.gift_restore', $g) }}">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.gift_restore') }}</x-ui.button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endif
