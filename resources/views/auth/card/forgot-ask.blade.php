{{--
    ⭐ পাসওয়ার্ড ভুলে গেছেন — ১. নাম দিন (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৬)।
    ⓘ নাম লগইনের মতোই — ইমেইল, মোবাইল বা ব্যবহারকারী; কোড যায় তাঁর খাতার ইমেইলে ([[PasswordCodeController::send()]])।
    ⛔ নাম থাকুক বা না থাকুক, পরের পর্দা একই।
--}}
<h2 class="sig-tt">{{ __('auth.card.forgot_title') }}</h2>
<p class="sig-ts">{{ __('auth.card.forgot_lead') }}</p>

@if ($errors->any())
    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('password.code.send') }}" x-data="{ busy: false }"
      @submit="busy ? $event.preventDefault() : (busy = true)">
    @csrf
    <div class="sig-fl">
        <input id="identifier" name="identifier" type="text" placeholder=" " required autofocus maxlength="191"
               autocomplete="username" spellcheck="false" autocapitalize="none" value="{{ old('identifier') }}"
               @if ($errors->has('identifier')) aria-invalid="true" aria-describedby="sig-err" @endif>
        <label for="identifier">{{ __('auth.card.identifier') }}</label>
    </div>

    <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
        <span x-show="!busy">{{ __('auth.card.send_code') }}</span>
        <span x-show="busy" x-cloak>{{ __('auth.card.sending') }}</span>
    </button>
</form>

<p class="sig-ql"><a href="{{ route('login') }}" class="sig-link">{{ __('auth.card.back') }}</a></p>
