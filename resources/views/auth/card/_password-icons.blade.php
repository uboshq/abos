{{--
    ⭐ পাসওয়ার্ডের বাক্সে দুটো চিহ্ন — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ১–২):
    👁 চোখ — চেপে ধরলে দেখা যায়, ছাড়লে আবার লুকায়। 🔒 তালা — চাপলে তালা খোলে, পাসওয়ার্ড খোলা থাকে; আবার চাপলে বন্ধ।
    ⓘ চারপাশে `signinPassword` বা `signinNewPassword` থাকতে হয় ([[signin-card.js]])। কীবোর্ডে চোখ: Space বা Enter চেপে ধরুন।
--}}
<span class="sig-ics">
    <button type="button" class="sig-ib"
            title="{{ __('auth.card.hold_to_show') }}" aria-label="{{ __('auth.card.hold_to_show') }}"
            @pointerdown="hold" @pointerup="release" @pointerleave="release" @pointercancel="release"
            @keydown.space.prevent="hold" @keyup.space="release" @keydown.enter.prevent="hold" @keyup.enter="release" @blur="release">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
        </svg>
    </button>
    <button type="button" class="sig-ib sig-ib--lock" :aria-pressed="pressed" @click="toggle"
            title="{{ __('auth.card.keep_open') }}" aria-label="{{ __('auth.card.keep_open') }}">
        <svg x-show="! open" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>
        </svg>
        <svg x-show="open" x-cloak width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>
        </svg>
    </button>
</span>
