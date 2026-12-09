{{--
    ⭐ আমন্ত্রণ শেষ — পাসওয়ার্ড বসানো হলো (পর্দা ৩) বা Google / Microsoft / অফিসের SSO যুক্ত হলো (পর্দা ৪); নমুনা, ৯ ডিসেম্বর ২০২৬।
    ⛔ ঢোকানো নয় — "লগইন পাতায় যান", সেখানে সাধারণ দরজা ([[InviteController]])।

    @param string      $how    password | google | microsoft | oidc
    @param string|null $email  provider যে অ্যাকাউন্ট বলল — কেবল দেখানো
--}}
@php
    $byPassword = $how === \App\Models\UserInvite::PASSWORD;
    $provider = $byPassword ? '' : __('auth.sso.name.'.(in_array($how, \App\Models\SsoApp::PROVIDERS, true) ? $how : 'any'));
@endphp
<div class="sig-okstate">
    <div class="sig-tick" aria-hidden="true">✓</div>
    <h2 class="sig-tt" role="status">{{ $byPassword ? __('auth.invite.done_password') : __('auth.invite.done_sso', ['provider' => $provider]) }}</h2>
    @if (! $byPassword)
        <p class="sig-ts" translate="no">{{ $email ? $email.' · '.$provider : $provider }}</p>
    @endif
    <p class="sig-ts">{{ $byPassword ? __('auth.invite.done_password_lead') : __('auth.invite.done_sso_lead', ['provider' => $provider]) }}</p>
</div>
<a class="sig-go" href="{{ route('login') }}">{{ __('auth.invite.to_login') }}</a>
@if (! $byPassword)
    <p class="sig-info">{{ __('auth.invite.no_password_yet') }}</p>
@endif
