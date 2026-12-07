{{--
    ⭐ চালু হলো — এক লাইনের নিশ্চিত বার্তা, কোন ডিভাইসে আর কবে (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১৬)।

    ⓘ "ড্যাশবোর্ডে যান" যেতে-চাওয়া পাতায় ফেরে (`passkey.later`, প্রস্তাবের "এখন না"-র একই পথ) — প্রস্তাবের আগে যেখানে যাচ্ছিলেন।

    @param \App\Models\Passkey $passkey   ⓘ `$key` নয় — পাতার ⋮-এর লুপ ([[auth.signin]]) ঐ নামটা ঢেকে দেয়
--}}
<div class="sig-okstate">
    <div class="sig-tick" aria-hidden="true">✓</div>
    <h2 class="sig-tt">{{ __('auth.card.passkey_on_title') }}</h2>
    <p class="sig-ts">{{ __('auth.card.passkey_on_where', ['device' => $passkey->label, 'date' => $passkey->created_at?->translatedFormat('j F')]) }}</p>
</div>

<form method="POST" action="{{ route('passkey.later') }}">
    @csrf
    <button type="submit" class="sig-go">{{ __('auth.card.go_dashboard') }}</button>
</form>

<p class="sig-ql">{{ __('auth.card.devices_hint') }} <a href="{{ route('me.devices') }}" class="sig-link">{{ __('auth.card.devices_path') }}</a></p>
