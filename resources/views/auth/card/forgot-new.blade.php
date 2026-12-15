{{--
    ⭐ পাসওয়ার্ড ভুলে গেছেন — ৩. নতুন পাসওয়ার্ড (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৮: "শক্তি মাপা হয় · আগের
    পাসওয়ার্ড চলবে না")।

    ⓘ শক্তি-মাপক কেবল দেখায় ([[signin-card.js::strength()]]); আটকায় সার্ভার — কর্মীর দরজার সমান নিয়ম: ৮ অক্ষর (বড় ক্ষমতায় ১২), অক্ষর ও
    সংখ্যা, ফাঁসের তালিকায় নেই, আর এখনকারটা নয় ([[PasswordCodeController::store()]])।
--}}
<h2 class="sig-tt">{{ __('auth.card.new_title') }}</h2>

@if ($errors->any())
    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('password.code.store') }}" x-data="signinNewPassword" @submit="send">
    @csrf
    <input type="text" name="username" autocomplete="username" value="{{ $typed ?? '' }}" hidden readonly tabindex="-1" aria-hidden="true">
    <div class="sig-fl sig-fl--pw">
        <input id="password" name="password" :type="type" type="password" placeholder=" " required autofocus
               autocomplete="new-password" minlength="8" @input="typeFirst" @keyup="caps"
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
        <span x-show="!busy">{{ __('auth.card.change_password') }}</span>
        <span x-show="busy" x-cloak>{{ __('auth.card.saving') }}</span>
    </button>
</form>

<p class="sig-info">{{ __('auth.card.others_out') }}</p>
