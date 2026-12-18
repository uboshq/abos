{{-- ⭐ গ্যাপ ৪৬ — ক্রেতা পাঠানোর আগে ঠিকানা আর ফোন ঠিক করেন; ⓘ খোলার ঘর <details> (CSP: কোনো ইনলাইন JS নয়); নিয়ম আর তালা সার্ভারে [[BuyerAddressFix]] --}}
<details data-address-fix class="text-sm">
    <summary class="cursor-pointer text-(--color-link) underline">{{ __('commerce::address_fix.button') }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 space-y-2">
        @csrf
        @method('PUT')
        <p class="text-(--color-ink-muted)">{{ __('commerce::address_fix.hint', ['area' => $order->ship_area ?? '—', 'max' => \App\Modules\Commerce\Services\BuyerAddressFix::MAX_CHANGES]) }}</p>
        <label class="block space-y-1">
            <span>{{ __('commerce::address_fix.address') }}</span>
            <textarea name="ship_address" rows="2" maxlength="500" required class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">{{ old('ship_address', $order->ship_address) }}</textarea>
        </label>
        @if ($phoneEdit ?? false)
        <label class="block space-y-1">
            <span>{{ __('commerce::address_fix.phone') }}</span>
            <input type="tel" name="ship_phone" maxlength="20" required inputmode="tel" value="{{ old('ship_phone', $order->ship_phone) }}" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
        </label>
        @else
            <p class="text-(--color-ink-muted)">{{ __('commerce::address_fix.phone_login') }}</p>
        @endif
        <button type="submit" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1">{{ __('commerce::address_fix.save') }}</button>
    </form>
</details>
