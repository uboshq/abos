{{-- ⭐ E7 — উপহার: টিক, বার্তা (শুধু লেখা), মোড়ক (দোকানের মোড়কের পণ্য বিক্রিতে থাকলে) ([[GiftOptions]]) --}}
<fieldset class="space-y-2 rounded-(--radius-field) border border-(--color-border) p-3" x-data="{ gift: @js((bool) old('is_gift')) }">
    <legend class="px-1 text-sm font-semibold">{{ __('commerce::gift.title') }}</legend>
    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" name="is_gift" value="1" class="mt-1" x-model="gift" @checked(old('is_gift'))>
        <span>{{ __('commerce::gift.is_gift') }}</span>
    </label>
    <div class="space-y-2" x-show="gift" x-cloak>
        <label for="gift_message" class="block text-sm">{{ __('commerce::gift.message') }}</label>
        <textarea id="gift_message" name="gift_message" rows="3" maxlength="{{ \App\Modules\Commerce\Services\GiftOptions::MAX_MESSAGE }}" aria-describedby="gift_message-hint"
                  class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 text-sm">{{ old('gift_message') }}</textarea>
        <p id="gift_message-hint" class="text-xs text-(--color-ink-muted)">{{ __('commerce::gift.message_hint') }}</p>
        @error('gift_message')
            <p class="text-xs text-(--color-danger)">{{ $message }}</p>
        @enderror
        @if ($wrapOffer = \App\Modules\Commerce\Services\GiftOptions::wrapOffer($shop))
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="gift_wrap" value="1" class="mt-1" @checked(old('gift_wrap'))>
                <span>{{ __('commerce::gift.wrap', ['name' => $wrapOffer['name']]) }} <span class="tabular-nums text-(--color-ink-muted)">+ {{ $shop->currency }} {{ \App\Core\Support\Money::format($wrapOffer['price'], 2) }}</span></span>
            </label>
        @endif
        @error('gift_wrap')
            <p class="text-xs text-(--color-danger)">{{ $message }}</p>
        @enderror
    </div>
    @error('is_gift')
        <p class="text-xs text-(--color-danger)">{{ $message }}</p>
    @enderror
</fieldset>
