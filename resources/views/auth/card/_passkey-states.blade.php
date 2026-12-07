{{--
    ⭐ আঙুল বা মুখ — অপেক্ষা আর না-মেলা (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১৮ ও ২০)। ⓘ `signinPasskey`-এর ভিতরে বসে।

    ⓘ কম্পিউটারের নিজের জানালা ("Windows Security · Making sure it's you") ব্রাউজার খোলে — সেটা আমাদের পর্দা নয়, তাই এখানে
    কেবল কার্ডের দিকটা: ঘুরন্ত চাকা, কী করতে হবে, আর "বাতিল"। না মিললে বা বাতিল করলে একটাই কথা — আবার চেষ্টা, অথবা পাসওয়ার্ড;
    কেউ আটকে থাকেন না।

    @param string $waitText   অপেক্ষার লেখা (ঢোকা বা চালু করা)
--}}
<div class="sig-wait" x-show="waiting" x-cloak>
    <span class="sig-spin" aria-hidden="true"></span>
    <span role="status">{{ $waitText ?? __('auth.card.passkey_waiting') }}</span>
</div>
<button type="button" class="sig-ghost" x-show="waiting" x-cloak @click="cancel">{{ __('auth.card.cancel') }}</button>

<div role="alert" class="sig-err" x-show="failed" x-cloak>
    <span x-show="! unsupported">{{ __('auth.card.passkey_failed') }}</span>
    <span x-show="unsupported">{{ __('auth.card.passkey_unsupported') }}</span>
</div>
