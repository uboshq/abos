{{--
    ⭐ Google / Microsoft / SSO মিলল — "✓ স্বাগতম", অ্যাকাউন্ট · provider, গত লগইন, "এটা আমি নই"; এক মুহূর্ত পরে পাতা
    (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৫-এর উপরের অর্ধেক; [[SingleSignOnController::welcome()]])।

    ⓘ আঙুল/মুখের "স্বাগতম"-এর একই গড়ন (পর্দা ১৯) — কেবল এখানে সার্ভার নিজেই আঁকে, কারণ ফেরাটা পুরো পাতার।

    @param \App\Models\User $who
    @param string      $provider  "Google" / "Microsoft" / "অফিসের SSO"
    @param string|null $email     provider যে অ্যাকাউন্ট বলল — কেবল দেখানো
    @param string|null $last      গত লগইন ([[LastSignIn]])
    @param string      $next      যে পাতায় যাবেন
--}}
<div class="sig-okstate" data-sso-in data-next="{{ $next }}">
    <div class="sig-tick" aria-hidden="true">✓</div>
    <h2 class="sig-tt" role="status">{{ __('auth.card.welcome', ['name' => $who->name]) }}</h2>
    <p class="sig-ts">{{ $email ? $email.' · '.$provider : $provider }}</p>
    <p class="sig-ts">{{ __('auth.card.opening') }}</p>
    @if ($last)
        <p class="sig-last">
            {{ __('auth.card.last_sign_in') }} <span>{{ $last }}</span><br>
            <a href="{{ route('me.devices', ['not_me' => 1]) }}" class="sig-link sig-link--warn">{{ __('auth.card.not_me') }}</a>
        </p>
    @endif
    <p class="sig-ql"><a href="{{ $next }}" class="sig-link">{{ __('auth.sso.go_on') }}</a></p>
</div>
<script @nonce>
    (function () {
        var box = document.querySelector('[data-sso-in]');
        if (!box) { return; }
        setTimeout(function () { window.location.replace(box.getAttribute('data-next')); }, 1500);
    })();
</script>
