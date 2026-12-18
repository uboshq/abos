{{-- ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে বাতিল; ⓘ খোলার ঘর <details> (CSP: কোনো ইনলাইন JS নয়); নিয়ম আর তালা সার্ভারে [[BuyerCancels]] --}}
<details data-buyer-cancel class="text-sm">
    <summary class="cursor-pointer text-(--color-danger) underline">{{ __('commerce::buyer_cancel.button') }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 space-y-2">
        @csrf
        <p class="text-(--color-ink-muted)">{{ __('commerce::buyer_cancel.confirm') }}</p>
        <label class="block space-y-1">
            <span>{{ __('commerce::buyer_cancel.note') }}</span>
            <input type="text" name="note" maxlength="200" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
        </label>
        <button type="submit" class="rounded-(--radius-field) border border-(--color-danger) px-3 py-1 text-(--color-danger)">{{ __('commerce::buyer_cancel.button') }}</button>
    </form>
</details>
