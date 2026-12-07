{{--
    ⭐ পাঁচ বার ভুল — কিছুক্ষণ বন্ধ (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৫)।

    ⓘ সময়টা সার্ভারের খাতা থেকে ([[LoginLock::until()]]) — পাতা গোনে, শূন্যে পৌঁছালে পাতা নতুন করে খোলে আর সার্ভার আবার
    মাপে। ⛔ কোন নাম, সেটা পর্দায় নেই: তালা টাইপ করা নামের উপর, অ্যাকাউন্ট থাকুক বা না থাকুক একই পর্দা।
    ⓘ "অন্য নামে ঢুকুন" — একই কম্পিউটারে অন্য কেউ যেন পনেরো মিনিট আটকে না থাকেন (নমুনায় নেই; ABOS-এর যোগ)।

    @param \Illuminate\Support\Carbon $lockedUntil
--}}
@php
    $seconds = max(1, (int) now()->diffInSeconds($lockedUntil, false));
@endphp
<div class="sig-state" role="alert">
    <div class="sig-bigic sig-bigic--red" aria-hidden="true">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
    </div>
    <h2 class="sig-tt">{{ __('auth.card.locked_title', ['minutes' => \App\Core\Security\LoginLock::MINUTES]) }}</h2>
    <p class="sig-ts">{{ __('auth.card.locked_lead', ['tries' => \App\Core\Security\LoginLock::TRIES]) }}</p>
</div>

<p class="sig-count num" x-data="signinCountdown({{ $seconds }})" x-text="text"
   role="timer" aria-label="{{ __('auth.card.locked_timer') }}">{{ sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60) }}</p>

<a href="{{ route('password.request') }}" class="sig-ghost">{{ __('auth.card.locked_forgot') }}</a>
<p class="sig-ql">{{ __('auth.card.locked_not_me') }}</p>

<form method="POST" action="{{ route('login.restart') }}" class="sig-ql">
    @csrf
    <button type="submit" class="sig-link">{{ __('auth.card.locked_other') }}</button>
</form>
