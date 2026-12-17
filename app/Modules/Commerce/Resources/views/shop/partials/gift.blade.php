{{-- ⭐ E7 — মোড়কের পণ্য: এই দোকানে প্রকাশিত একটা পণ্য, দাম দোকানের তালিকা থেকে; খালি = মোড়ক নেই ([[GiftOptions]]) --}}
<div class="mt-3 grid gap-3 sm:grid-cols-2">
    <x-ui.select name="gift_wrap_product_id" :label="__('commerce::gift.wrap_product')" :placeholder="__('commerce::gift.no_wrap')"
                 :options="\App\Modules\Commerce\Services\GiftOptions::wrapChoices($shop)" :selected="old('gift_wrap_product_id', $shop->gift_wrap_product_id)"
                 :hint="$shop->exists ? __('commerce::gift.wrap_product_hint') : __('commerce::gift.wrap_product_later')" />
</div>
