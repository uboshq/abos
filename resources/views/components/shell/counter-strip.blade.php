@props(['title' => ''])
{{-- ⭐ কাউন্টার মোডের পাতলা সারি — কোম্পানি · শাখা · কে বিল করছেন, ডানে ঘণ্টা আর "✕ বন্ধ করুন" (মালিক, ২৬ নভেম্বর ২০২৬, নমুনা) --}}
@php
    $user = auth()->user();
@endphp
<div data-counter-strip
     class="sticky top-0 z-40 flex h-10 items-center gap-3 px-4 text-sm text-(--color-ink-inverse) print-hide"
     style="background: var(--color-brand-700)">
    {{-- ⓘ ABOS-এর জীবন্ত লোগো, ছোট — সাদা ঘরে (মালিক, ২৬ নভেম্বর ২০২৬) --}}
    <span class="flex h-(--spacing-field-compact) items-center rounded-(--radius-field) bg-(--color-surface-card) px-2">
        <x-brand.live-logo class="counter-logo" />
    </span>
    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" style="background: var(--color-warning)" data-counter-mode>
        {{ __('core.counter.mode') }} · {{ $title }}
    </span>
    {{-- ⭐ কোম্পানি বড় আর মোটা, শাখা হলুদ গোল ঘরে — বেশি চোখে পড়ে (মালিক, ২৬ নভেম্বর ২০২৬) --}}
    <span class="flex min-w-0 items-center gap-2.5">
        <b class="truncate font-extrabold" style="font-size: 19px">{{ $user?->currentCompany?->name() }}</b>
        @if ($user?->currentBranch)
            <span class="shrink-0 rounded-full px-3.5 py-0.5 font-extrabold" data-counter-branch>{{ $user->currentBranch->name() }}</span>
        @endif
    </span>
    {{-- ⓘ পাতার নিজের অংশ (POS-এর বিক্রি · বদল · পুরনো কেনা · ফেরত বাক্স, মালিকের নমুনা ১১ ডিসেম্বর ২০২৬) — অন্য পাতায় খালি, সারি আগের মতো --}}
    @stack('counter-strip-mode')
    {{-- ⓘ পুরো কালি, `opacity-80` নয় — ৮০% সাদায় brand-700 জমিনে ৩.৭৪:১ ছিল (axe color-contrast, ১০ ডিসেম্বর ২০২৬); ink-inverse আর brand-700
         জোড়াটা নিজে ৪.৫ পাশ করে (tokens.css), অস্বচ্ছতা কমিয়ে সেটা ভাঙা হচ্ছিল। রং, মাপ, জায়গা একই। --}}
    <span class="hidden truncate md:inline">{{ __('core.counter.billing_by', ['name' => $user?->name]) }}</span>
    <span class="ms-auto flex items-center gap-2">
        @stack('counter-strip-right')
        {{-- ⭐ ＋ তৈরি — কাউন্টারেও (মালিক, ১৫ ডিসেম্বর ২০২৬: "Counter top bare create botameo daw") --}}
        <x-shell.create-menu />
        <x-shell.notification-bell />
        <button type="button" data-counter-close
                class="rounded-(--radius-field) bg-(--color-surface-card) px-3 py-1 text-xs font-bold text-(--color-danger)">✕ {{ __('core.counter.close') }}</button>
    </span>
</div>
