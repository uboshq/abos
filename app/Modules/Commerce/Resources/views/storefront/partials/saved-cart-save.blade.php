{{--
    ⭐ E5 — দোকানের পাতায় "কার্ট রাখুন" ([[SavedCartController::store()]])।
    ⓘ চেকআউট-ফর্মের ভেতরে বসে: একই পরিমাণের ঘর, আলাদা বোতাম (formaction, formnovalidate — ফোন-ঠিকানা লাগে না)।
--}}
@if ($buyer)
    <section data-boxed aria-labelledby="saved-cart-h" class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 id="saved-cart-h" class="font-semibold">{{ __('commerce::saved.title') }}</h2>
        <p id="saved-cart-hint" class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.save_hint') }}</p>
        <div class="flex flex-wrap items-end gap-3">
            <x-ui.field name="cart_name" :label="__('commerce::saved.name')" maxlength="60" />
            <x-ui.button type="submit" tone="secondary" formaction="{{ route('commerce.saved.store', $shop->public_id) }}" formnovalidate
                         aria-describedby="saved-cart-hint">{{ __('commerce::saved.save') }}</x-ui.button>
        </div>
    </section>
@endif
