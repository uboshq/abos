{{--
    ⭐ Authenticator — প্রথমবার চালু করা (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৯: "পাসওয়ার্ডে ঢোকার পর · ফোনের অ্যাপে QR
    স্ক্যান · কোড দিয়ে নিশ্চিত")।

    ⓘ দুই অবস্থা — চাবি এখনো বসেনি: কেন আর "চালু করুন" (চাবি বসানো POST, GET-এ কিছু বদলায় না) · চাবি বসেছে: QR, হাতে লেখার
    চাবি, ফোনে খোলার ঠিকানা আর ছয় ঘর। ⛔ চালু হয় কেবল প্রথম কোড মেলার পরে ([[MfaService::confirm()]]) — ভুল করে না-বসা
    অ্যাপ নিয়ে কেউ নিজেকে বাইরে আটকে ফেলেন না।

    @param string|null $secret
    @param string|null $uri     otpauth:// ঠিকানা
--}}
<h2 class="sig-tt">{{ __('auth.card.setup_title') }}</h2>

@if (session('status'))
    <div role="status" class="sig-info">{{ session('status') }}</div>
@endif

@if ($errors->any())
    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
@endif

@if (! $secret)
    <p class="sig-ts">{{ __('auth.mfa_why') }}</p>

    <form method="POST" action="{{ route('mfa.begin') }}" x-data="{ busy: false }"
          @submit="busy ? $event.preventDefault() : (busy = true)">
        @csrf
        <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">{{ __('auth.mfa_turn_on') }}</button>
    </form>
@else
    <p class="sig-ts">{{ __('auth.card.setup_lead') }}</p>

    {{-- ⓘ QR সার্ভারে আঁকা, অফলাইনে ([[QrCode]]) — গোপন চাবি কোনো বাইরের সেবায় যায় না --}}
    <div class="sig-qr">
        {!! \App\Core\Support\QrCode::svg($uri, scale: 5, quiet: 4, title: __('auth.card.setup_qr')) !!}
    </div>

    <p class="sig-sub">{{ __('auth.card.setup_type') }} <code class="sig-key" translate="no">{{ \App\Core\Security\Totp::readable($secret) }}</code></p>
    <p class="sig-ql"><a href="{{ $uri }}" class="sig-link">{{ __('auth.mfa_uri_hint') }}</a></p>

    <form method="POST" action="{{ route('mfa.confirm') }}" x-data="{ busy: false }"
          @submit="busy ? $event.preventDefault() : (busy = true)">
        @csrf
        @include('auth.card._digits', ['name' => 'code', 'id' => 'code'])

        <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
            <span x-show="!busy">{{ __('auth.card.setup_go') }}</span>
            <span x-show="busy" x-cloak>{{ __('auth.card.checking') }}</span>
        </button>
    </form>
@endif

{{-- ⓘ বাধ্যতামূলক হলে ([[SuperAdminMustHaveTwoSteps]]) "পরে" চাপলেও এখানে ফেরে — পথটা তবু থাকে, অন্যদের জন্য এটা নিজের ইচ্ছা --}}
<p class="sig-ql"><a href="{{ route('dashboard') }}" class="sig-link">{{ __('auth.card.setup_later') }}</a></p>
