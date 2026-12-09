{{--
    ⭐ পাসওয়ার্ড ভুলে গেছেন — ২. কোড দিন (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৭: "৬ অঙ্ক · ৫ মিনিট মেয়াদ ·
    আবার পাঠানো যায়")।

    ⓘ "আবার পাঠান" এক মিনিট পরে চালু হয় — বোতামের লেখায় উল্টো-গণনা; সার্ভারও একই সীমা মানে
    ([[PasswordResetCodes::RESEND_SECONDS]]), তাই ঘড়ি বদলে আগে পাঠানো যায় না।

    @param string $sentTo    কোথায় গেল — টাইপ করা ইমেইল ঢেকে, নইলে সাধারণ কথা
    @param int    $resendIn  আবার পাঠাতে আর কত সেকেন্ড
--}}
<div class="sig-state">
    <div class="sig-bigic" aria-hidden="true">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>
        </svg>
    </div>
    <h2 class="sig-tt">{{ __('auth.card.code_sent_title') }}</h2>
    <p class="sig-ts">{{ $sentTo }} · {{ __('auth.card.code_life', ['minutes' => \App\Core\Security\PasswordResetCodes::MINUTES]) }}</p>
</div>

@if (session('code_sent_again'))
    <div role="status" class="sig-ok-note">{{ __('auth.card.sent_again') }}</div>
@endif

@if ($errors->any())
    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('password.code.check') }}" x-data="{ busy: false }"
      @submit="busy ? $event.preventDefault() : (busy = true)">
    @csrf
    @include('auth.card._digits', ['name' => 'code', 'id' => 'code'])

    <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
        <span x-show="!busy">{{ __('auth.card.verify') }}</span>
        <span x-show="busy" x-cloak>{{ __('auth.card.checking') }}</span>
    </button>
</form>

<form method="POST" action="{{ route('password.code.again') }}" class="sig-ql" x-data="signinCountdown({{ (int) $resendIn }}, 'stay')">
    @csrf
    <span>{{ __('auth.card.no_code') }}</span>
    <button type="submit" class="sig-link" :disabled="running" :aria-disabled="waiting" @disabled($resendIn > 0)>
        <span x-show="running" @if ($resendIn <= 0) x-cloak @endif x-text="label" data-template="{{ __('auth.card.send_again_in') }}">{{ __('auth.card.send_again_in', ['seconds' => $resendIn]) }}</span>
        <span x-show="! running" @if ($resendIn > 0) x-cloak @endif>{{ __('auth.card.send_again') }}</span>
    </button>
</form>

<p class="sig-ql"><a href="{{ route('login') }}" class="sig-link">{{ __('auth.card.back') }}</a></p>
