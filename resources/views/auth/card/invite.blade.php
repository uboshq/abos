{{--
    ⭐ লগইনের আমন্ত্রণ — যাঁকে লিংক পাঠানো হলো (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ২; [[InviteController::show()]])।

    ⓘ উপরে জোড়ার বোতাম — কেবল এই কোম্পানিতে চালু আর চাবি বসানো উপায়; নিচে "অথবা নিজের পাসওয়ার্ড", পাসওয়ার্ড ভুলে
    যাওয়ার নতুন পাসওয়ার্ডের একই ঘর আর শক্তি-মাপক ([[auth.card.forgot-new]])। ⛔ আটকায় সার্ভার — কর্মীর দরজার সমান নিয়ম।

    @param string                          $token
    @param \App\Models\User                $who
    @param string                          $companyName
    @param \Illuminate\Support\Carbon      $until
    @param list<string>                    $ssoWays
    @param bool                            $twoStep
--}}
<h2 class="sig-tt">{{ __('auth.invite.welcome', ['name' => $who->name]) }}</h2>
<p class="sig-ts">{{ __('auth.invite.lead', ['company' => $companyName]) }}</p>
<p class="sig-ts" translate="no">{{ $who->email }}</p>

@if ($errors->any())
    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
@endif

@if (! empty($ssoWays))
    <form method="POST" action="{{ route('invite.sso', $token) }}" class="sig-invite-ways">
        @csrf
        @foreach ($ssoWays as $way)
            <button type="submit" name="provider" value="{{ $way }}" class="sig-ghost">
                @include('auth.card._sso-icon', ['way' => $way])
                {{ __('auth.invite.link.'.$way) }}
            </button>
        @endforeach
    </form>
    <div class="sig-or"><span>{{ __('auth.invite.or_password') }}</span></div>
@endif

<form method="POST" action="{{ route('invite.password', $token) }}" x-data="signinNewPassword" @submit="send">
    @csrf
    <input type="text" name="username" autocomplete="username" value="{{ $who->email }}" hidden readonly tabindex="-1" aria-hidden="true">
    <div class="sig-fl sig-fl--pw">
        <input id="password" name="password" :type="type" type="password" placeholder=" " required
               autocomplete="new-password" minlength="12" @input="typeFirst" @keyup="caps"
               aria-describedby="sig-meter-text @if ($errors->has('password')) sig-err @endif"
               @if ($errors->has('password')) aria-invalid="true" @endif>
        <label for="password">{{ __('auth.card.new_password') }}</label>
        @include('auth.card._password-icons')
    </div>
    <p x-show="capsOn" x-cloak class="sig-caps" role="status">{{ __('auth.card.caps') }}</p>

    <div class="sig-meter" :class="'is-' + level" role="meter" aria-label="{{ __('auth.card.strength_label') }}"
         aria-valuemin="0" aria-valuemax="4" :aria-valuenow="score"><i :style="bar"></i></div>
    <p class="sig-mtx" id="sig-meter-text" :class="'is-' + level" aria-live="polite">
        <span x-show="level === 'strong'">{{ __('auth.card.strength_strong') }}</span>
        <span x-show="level === 'fair'" x-cloak>{{ __('auth.card.strength_fair') }}</span>
        <span x-show="level === 'weak'" x-cloak>{{ __('auth.card.strength_weak') }}</span>
        · <span x-text="lengthLabel" data-template="{{ __('auth.card.strength_length') }}">{{ __('auth.card.strength_length', ['count' => 0]) }}</span>
        <span x-show="has.cases">· {{ __('auth.card.strength_cases') }}</span>
        <span x-show="has.digit">· {{ __('auth.card.strength_digit') }}</span>
        <span x-show="has.symbol">· {{ __('auth.card.strength_symbol') }}</span>
    </p>
    <p class="sig-sub sig-sub--left">{{ __('auth.password_rule') }}</p>

    <div class="sig-fl">
        <input id="password_confirmation" name="password_confirmation" :type="type" type="password" placeholder=" " required
               autocomplete="new-password" @input="typeSecond">
        <label for="password_confirmation">{{ __('auth.card.again_label') }}</label>
        <span class="sig-okm" x-show="matches" x-cloak role="status" aria-label="{{ __('auth.card.matches') }}">✓</span>
    </div>

    <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
        <span x-show="!busy">{{ __('auth.invite.set_password') }}</span>
        <span x-show="busy" x-cloak>{{ __('auth.invite.saving') }}</span>
    </button>
</form>

<p class="sig-info">
    {{ __('auth.invite.once', ['until' => $until->format('d-m-Y H:i'), 'hours' => \App\Core\Security\InviteLinks::HOURS]) }}
    @if ($twoStep)
        {{ __('auth.invite.two_step') }}
    @endif
</p>
