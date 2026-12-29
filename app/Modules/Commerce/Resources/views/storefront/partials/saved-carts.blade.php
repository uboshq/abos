{{--
    ⭐ E5 — অ্যাকাউন্টে নিজের রাখা কার্ট (খোলা, নাম বদল, মোছা) আর পছন্দের তালিকার শেয়ার-লিংক ([[SavedCartController]])।
    ⓘ ডেটা সার্ভিস থেকে, এই দোকানের, সেশনের নিজের ক্রেতার।
--}}
@php($savedCarts = app(\App\Modules\Commerce\Services\SavedCarts::class)->forBuyer($shop, $customer))
<section data-boxed aria-labelledby="saved-carts-h" data-saved-carts class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 id="saved-carts-h" class="font-semibold">{{ __('commerce::saved.title') }}</h2>
    @forelse ($savedCarts as $c)
        <div class="flex flex-wrap items-end justify-between gap-2 border-t border-(--color-border) pt-2">
            <p class="min-w-0 flex-1">
                <a href="{{ route('commerce.saved.open', [$shop->public_id, $c->id]) }}" class="font-medium underline">{{ $c->name }}</a>
                <span class="text-sm text-(--color-ink-muted)">· {{ __('commerce::saved.lines', ['n' => count($c->lines)]) }}</span>
            </p>
            <form method="POST" action="{{ route('commerce.saved.rename', [$shop->public_id, $c->id]) }}" class="flex items-end gap-2">
                @csrf
                <x-ui.field name="name" :id="'saved-cart-name-'.$c->id" :label="__('commerce::saved.rename')" :value="$c->name" maxlength="60" required />
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::saved.rename') }}</x-ui.button>
            </form>
            <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('commerce.saved.destroy', [$shop->public_id, $c->id]) }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::saved.delete') }}</x-ui.button>
            </form>
        </div>
    @empty
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.none') }}</p>
    @endforelse
</section>
@include('commerce::storefront.partials.wishlist-share')
