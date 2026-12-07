{{--
    ⭐ পরের দিন — নাম মনে আছে, আর আঙুল/মুখ চালু (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১৭; অপেক্ষা ১৮, না-মেলা ২০)।

    ⓘ বড় বোতাম এখন আঙুল বা মুখ; পাসওয়ার্ড নিচে, একই নামে। "বদলান" আর "অন্য উপায়" সাধারণ কার্ডে নেয় (`?other=1`) —
    মনে রাখা নাম মোছে না; সেটা মোছে "মনে রাখুন" টিক ছাড়া ঢুকলে ([[LoginController::finish()]])।
    ⛔ নামটা কেবল এই ব্রাউজারের "মনে রাখুন"-এর এনক্রিপ্ট করা কুকি থেকে ([[LoginController::card()]])।

    @param \App\Models\User $who
    @param string           $typed   মনে রাখা পরিচয়
--}}
<div class="sig-who">
    <span class="sig-av" aria-hidden="true">{{ mb_substr(trim((string) $who->name), 0, 1) ?: '?' }}</span>
    <div class="sig-who-name">
        <b>{{ $who->name }}</b>
        <small>{{ $typed }}</small>
    </div>
    <a href="{{ route('login', ['other' => 1]) }}" class="sig-link" aria-label="{{ __('auth.card.change_label') }}">{{ __('auth.card.change') }}</a>
</div>

<div x-data="signinPasskey" data-passkey
     data-options="{{ route('login.passkey.options') }}" data-verify="{{ route('login.passkey') }}">
    @include('auth.card._passkey-states')

    <button type="button" class="sig-go sig-go--big" x-show="idle" @click="start">
        @include('auth.card._passkey-icon', ['kind' => 'finger'])
        <span x-show="! failed">{{ __('auth.card.passkey_enter') }}</span>
        <span x-show="failed" x-cloak>{{ __('auth.card.try_again') }}</span>
    </button>

    <div x-show="idle">
        <div class="sig-or"><span>{{ __('auth.card.or_password') }}</span></div>

        <form method="POST" action="{{ route('login.store') }}" x-data="{ busy: false }"
              @submit="busy ? $event.preventDefault() : (busy = true)">
            @csrf
            <input type="hidden" name="identifier" value="{{ $typed }}" autocomplete="username">
            <input type="hidden" name="remember" value="1">
            <input type="hidden" name="passkey_ok" value="0" data-passkey-ok>

            <div class="sig-fl sig-fl--pw" x-data="signinPassword">
                <input id="password" name="password" :type="type" type="password" placeholder=" " autocomplete="current-password" required
                       @keyup="caps" @keydown="caps">
                <label for="password">{{ __('auth.card.password') }}</label>
                @include('auth.card._password-icons')
                <p x-show="capsOn" x-cloak class="sig-caps" role="status">{{ __('auth.card.caps') }}</p>
            </div>

            <p class="sig-fg"><a href="{{ route('password.request') }}" class="sig-link">{{ __('auth.card.forgot') }}</a></p>

            <button type="submit" class="sig-ghost" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
                <span x-show="!busy">{{ __('auth.card.password_enter') }}</span>
                <span x-show="busy" x-cloak>{{ __('auth.card.entering') }}</span>
            </button>
        </form>

        <p class="sig-ql">{{ __('auth.card.other_ways_line') }} <a href="{{ route('login', ['other' => 1]) }}" class="sig-link">{{ __('auth.card.other_ways_list') }}</a></p>
    </div>
</div>

@include('auth.card._passkey-ok')
