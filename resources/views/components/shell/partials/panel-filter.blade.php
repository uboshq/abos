{{-- ⭐ মডিউলের তালিকা ছাঁকার ঘর — সাইডবার থেকে আলাদা (১০০০ লাইনের সীমা; চলক সাইডবারের: $itemCount, $underBar, $activeModule) --}}
{{-- ⭐ পুরো চওড়া বারের নিচে এই ঘর নেই — SAP Fiori: একটাই খোঁজা (ওয়েবের মান ধাপ ২, ভুল ২)। পাতার নাম আধা মনে
     থাকলেও বারের খোঁজাতেই মেলে ([[SearchController::pagesMatching()]]), তাই এই কাজ হারায়নি। --}}
{{-- ⭐ "ABOS" (navy) রূপে বারের নিচেও ঘরটা থাকে — মালিক, ৬ ডিসেম্বর ২০২৬ ("সাইডবারের … সার্চ বার … ইন্টারন্যাশনাল
     স্ট্যান্ডার্ড?" — ServiceNow-এর Filter navigator, Azure-এর মেনু-খোঁজা; নমুনা "ABOS-নেভি-নমুনা") --}}
@if ($itemCount >= 10 && (! $underBar || \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)) === 'navy'))
    <label class="relative shrink-0 px-2 pt-2.5 pb-1">
        <span class="sr-only">
            {{ __('core.a11y.filter_this_menu', ['module' => $activeModule['label']]) }}
        </span>

        <span class="pointer-events-none absolute inset-y-0 start-4 flex items-center
                     text-(--color-ink-placeholder)" aria-hidden="true">
            <x-ui.icon name="search" :size="15" />
        </span>

        <input type="search"
               x-model="filter"
               placeholder="{{ __('core.a11y.filter_this_menu', ['module' => $activeModule['label']]) }}"
               class="h-(--spacing-field-dense) w-full rounded-(--radius-field) border border-(--color-border)
                      bg-(--color-surface-card) ps-8 pe-2 text-sm">
    </label>
@endif
