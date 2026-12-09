{{--
    ⭐ "পরের বার Windows Hello দিয়ে ঢুকবেন?" — পাসওয়ার্ডে ঢোকার পরে একবার (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১৪;
    "হ্যাঁ" চাপার পরের অপেক্ষা পর্দা ১৫)।

    ⓘ নমুনায় প্রস্তাবটা খালি লগইন-কার্ডের উপরে পর্দা টেনে; এখানে কার্ডের ভিতরেই — মানুষটা ততক্ষণে ঢুকে গেছেন, পেছনে খালি
    লগইন-ফর্ম দেখালে মনে হত আবার নাম-পাসওয়ার্ড চাইছে।
    ⛔ "এখন না" আর "আর জিজ্ঞেস করবেন না" দুটোই আসল ফর্ম — যেতে-চাওয়া পাতায় ফেরে ([[PasskeyController::later()]], [[never()]])।

    @param \App\Models\User $who
    @param string           $lock   "Windows Hello" / "Touch ID বা Face ID" / "আঙুল বা মুখ"
--}}
<div x-data="passkeyAdd" data-passkey-add
     data-options="{{ route('passkey.options') }}" data-store="{{ route('passkey.store') }}">

    <div class="sig-state" x-show="! waiting">
        <div class="sig-bigic sig-bigic--lg" aria-hidden="true">@include('auth.card._passkey-icon', ['kind' => 'finger', 'size' => 44])</div>
        <h2 class="sig-tt">{{ __('auth.card.offer_title', ['lock' => $lock]) }}</h2>
        <p class="sig-ts">{{ __('auth.card.offer_lead') }}</p>
    </div>

    <div x-show="waiting" x-cloak>
        <div class="sig-who">
            <span class="sig-av" aria-hidden="true">{{ mb_substr(trim((string) $who->name), 0, 1) ?: '?' }}</span>
            <div class="sig-who-name">
                <b>{{ $who->name }}</b>
                <small>{{ $who->login_id ?: $who->email }}</small>
            </div>
        </div>
        <div class="sig-wait">
            <span class="sig-spin" aria-hidden="true"></span>
            <span role="status">{{ __('auth.card.passkey_waiting_setup') }}</span>
        </div>
        <button type="button" class="sig-ghost" @click="cancel">{{ __('auth.card.cancel') }}</button>
    </div>

    <div role="alert" class="sig-err" x-show="failed" x-cloak>
        <span x-show="! unsupported">{{ __('auth.card.passkey_add_failed') }}</span>
        <span x-show="unsupported">{{ __('auth.devices.unsupported') }}</span>
    </div>

    <button type="button" class="sig-go" x-show="! waiting" @click="add">
        <span x-show="! failed">{{ __('auth.card.offer_yes') }}</span>
        <span x-show="failed" x-cloak>{{ __('auth.card.try_again') }}</span>
    </button>

    <form method="POST" action="{{ route('passkey.later') }}">
        @csrf
        <button type="submit" class="sig-ghost" x-show="! waiting">{{ __('auth.card.offer_not_now') }}</button>
    </form>
    <form method="POST" action="{{ route('passkey.never') }}" class="sig-ql" x-show="! waiting">
        @csrf
        <button type="submit" class="sig-link">{{ __('auth.card.offer_never') }}</button>
    </form>
</div>
