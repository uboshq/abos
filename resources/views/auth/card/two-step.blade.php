{{--
    ⭐ পাসওয়ার্ডের পরে Authenticator — একই কার্ডে (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১২)।

    ⓘ পাসওয়ার্ড মিলেছে, মানুষটা সেশনে অপেক্ষায় ([[LoginController::PENDING]], পাঁচ মিনিট) — নাম আর পাসওয়ার্ড আবার
    চাওয়া হয় না। "বদলান" অপেক্ষা মোছে, অন্য কেউ ঢুকতে পারেন। ⛔ নাম দেখানো নিরাপদ: পাসওয়ার্ড মেলার পরেই এই পর্দা।

    @param \App\Models\User $who
--}}
@php
    $initial = mb_substr(trim((string) $who->name), 0, 1) ?: '?';
    $typed = (string) data_get(session(\App\Http\Controllers\Auth\LoginController::PENDING), 'identifier', '');
@endphp
<div class="sig-who">
    <span class="sig-av" aria-hidden="true">{{ $initial }}</span>
    <div class="sig-who-name">
        <b>{{ $who->name }}</b>
        <small>{{ $typed }}</small>
    </div>
    <form method="POST" action="{{ route('login.restart') }}">
        @csrf
        <button type="submit" class="sig-link" aria-label="{{ __('auth.card.change_label') }}">{{ __('auth.card.change') }}</button>
    </form>
</div>

<h2 class="sig-tt">{{ __('auth.card.two_step_title') }}</h2>
<p class="sig-ts">{{ __('auth.card.two_step_lead') }}</p>

@error('code')
    {{-- ⓘ "কোডটা দিন" প্রথমবার দেখানো হয় না — পর্দাটাই সেটা বলে; কেবল ভুল কোডের বার্তা --}}
    @if ($message !== __('auth.code_needed'))
        <div role="alert" id="sig-err" class="sig-err">{{ $message }}</div>
    @endif
@enderror

<form method="POST" action="{{ route('login.code') }}" x-data="{ busy: false }"
      @submit="busy ? $event.preventDefault() : (busy = true)">
    @csrf
    @include('auth.card._digits', ['name' => 'code', 'id' => 'code', 'errorShown' => $errors->first('code') !== __('auth.code_needed')])

    <label class="sig-ck">
        <input type="checkbox" name="trust" value="1">
        <span>{{ __('auth.card.trust', ['days' => \App\Core\Security\TrustedComputers::DAYS]) }}</span>
    </label>

    <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
        <span x-show="!busy">{{ __('auth.card.verify') }}</span>
        <span x-show="busy" x-cloak>{{ __('auth.card.checking') }}</span>
    </button>
</form>
