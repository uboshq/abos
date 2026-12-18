{{--
    ⭐ E5 — পছন্দের তালিকার পড়ার-লিংক: বানানো, নতুন করা (পুরনোটা বন্ধ), বন্ধ করা ([[SavedCartController::share()]])।
    ⓘ তালিকায় কিছু থাকলে, বা লিংক আগে থেকে থাকলে তবেই দেখায়।
--}}
@php($wishShare = app(\App\Modules\Commerce\Services\WishlistShares::class)->of($shop, $customer))
@if ($wishShare !== null || $wishes->isNotEmpty())
    <section data-boxed aria-labelledby="wish-share-h" data-wish-share class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 id="wish-share-h" class="font-semibold">{{ __('commerce::saved.share_title') }}</h2>
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.share_hint') }}</p>
        @if ($wishShare !== null)
            <input type="text" readonly aria-label="{{ __('commerce::saved.share_title') }}" value="{{ route('commerce.wishlist.shared', [$shop->public_id, $wishShare->token]) }}"
                   class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-xs">
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('commerce.wishlist.share', $shop->public_id) }}">
                    @csrf
                    <input type="hidden" name="fresh" value="1">
                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::saved.share_fresh') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('commerce.wishlist.unshare', $shop->public_id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::saved.share_stop') }}</x-ui.button>
                </form>
            </div>
        @else
            <form method="POST" action="{{ route('commerce.wishlist.share', $shop->public_id) }}">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::saved.share_make') }}</x-ui.button>
            </form>
        @endif
    </section>
@endif
