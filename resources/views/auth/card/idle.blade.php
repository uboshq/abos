{{--
    ⭐ অনেকক্ষণ কিছু না করলে — "নিরাপত্তার জন্য বেরিয়ে গেছেন" (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৬)।

    ⓘ সময়টা কোম্পানির নীতি (`system.auto_logout_minutes`, [[IdleClock]]); বের করে দেয় [[LogsOutWhenIdle]], আর যে পাতায়
    ছিলেন সেটা `url.intended`-এ — আবার ঢুকলেই সেখানে। নাম আবার টাইপ করতে হয় না: কে ছিলেন সেটা সার্ভারের সেশনে
    ([[LoginController::card()]]), পাতায় কেবল দেখানো। "বদলান" — অন্য কেউ ঢুকবেন ([[LoginController::restart()]])।
    ⓘ আঙুল/মুখ চালু থাকলে বড় বোতাম সেটাই, পাসওয়ার্ড নিচে (পর্দা ১৭-এর মতো); না থাকলে কেবল পাসওয়ার্ড।

    @param \App\Models\User $who
    @param string           $typed       ঢোকার পরিচয় (লগইন আইডি, ইমেইল বা মোবাইল)
    @param int              $minutes
    @param bool             $capped      ঢোকার ১২ ঘণ্টার ছাদে বের হয়েছেন ([[IdleClock::capped()]])
    @param bool             $hasPasskey
    @param bool             $remember    এই ব্রাউজারে নাম মনে রাখা আছে কি না
--}}
<div class="sig-who">
    <span class="sig-av" aria-hidden="true">{{ mb_substr(trim((string) $who->name), 0, 1) ?: '?' }}</span>
    <div class="sig-who-name">
        <b>{{ $who->name }}</b>
        <small>{{ $typed }}</small>
    </div>
    <form method="POST" action="{{ route('login.restart') }}">
        @csrf
        <button type="submit" class="sig-link" aria-label="{{ __('auth.card.change_label') }}">{{ __('auth.card.change') }}</button>
    </form>
</div>

<div class="sig-state" role="status">
    <div class="sig-bigic" aria-hidden="true">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
    </div>
    <h2 class="sig-tt">{{ __('auth.card.idle_title') }}</h2>
    @if ($capped ?? false)
        <p class="sig-ts">{{ __('auth.card.idle_capped_lead', ['hours' => \App\Core\Security\IdleClock::ABSOLUTE_HOURS]) }}</p>
    @else
        <p class="sig-ts">{{ trans_choice('auth.card.idle_lead', $minutes, ['minutes' => $minutes]) }}</p>
    @endif
</div>

<div @if ($hasPasskey) x-data="signinPasskey" data-passkey
     data-options="{{ route('login.passkey.options') }}" data-verify="{{ route('login.passkey') }}" @endif>
    @if ($hasPasskey)
        @include('auth.card._passkey-states')

        <button type="button" class="sig-go sig-go--big" x-show="idle" @click="start">
            @include('auth.card._passkey-icon', ['kind' => 'finger'])
            <span x-show="! failed">{{ __('auth.card.passkey_enter') }}</span>
            <span x-show="failed" x-cloak>{{ __('auth.card.try_again') }}</span>
        </button>
    @endif

    <div @if ($hasPasskey) x-show="idle" @endif>
        @if ($hasPasskey)
            <div class="sig-or"><span>{{ __('auth.card.or_password') }}</span></div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" x-data="{ busy: false }"
              @submit="busy ? $event.preventDefault() : (busy = true)">
            @csrf
            <input type="hidden" name="identifier" value="{{ $typed }}" autocomplete="username">
            <input type="hidden" name="passkey_ok" value="0" data-passkey-ok>
            {{-- ⓘ "মনে রাখুন" আগে দেওয়া থাকলে থাকুক — নইলে আবার ঢোকাটাই মনে রাখা নাম মুছে দিত ([[LoginController::finish()]]) --}}
            @if ($remember)
                <input type="hidden" name="remember" value="1">
            @endif

            @if ($errors->any())
                <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
            @endif

            <div class="sig-fl sig-fl--pw" x-data="signinPassword">
                <input id="password" name="password" :type="type" type="password" placeholder=" " autocomplete="current-password" required
                       @if ($errors->any()) aria-invalid="true" aria-describedby="sig-err" @endif
                       @keyup="caps" @keydown="caps">
                <label for="password">{{ __('auth.card.password') }}</label>
                @include('auth.card._password-icons')
                <p x-show="capsOn" x-cloak class="sig-caps" role="status">{{ __('auth.card.caps') }}</p>
            </div>

            <button type="submit" class="{{ $hasPasskey ? 'sig-ghost' : 'sig-go' }}" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
                <span x-show="!busy">{{ __('auth.card.password_enter') }}</span>
                <span x-show="busy" x-cloak>{{ __('auth.card.entering') }}</span>
            </button>
        </form>
    </div>
</div>

@include('auth.card._passkey-ok')
