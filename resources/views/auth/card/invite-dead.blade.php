{{--
    ⭐ আমন্ত্রণের লিংক আর চলে না (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ৫) — মেয়াদ শেষ, আগেই ব্যবহার, বাতিল, বা অ্যাকাউন্ট বন্ধ:
    ⛔ সবগুলোতে একই কথা, কোনটা তা বলে না ([[InviteController::deadCard()]])।
--}}
<div class="sig-state" role="alert">
    <div class="sig-bigic sig-bigic--red" aria-hidden="true">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/><path d="M3 3l18 18"/>
        </svg>
    </div>
    <h2 class="sig-tt">{{ __('auth.invite.dead_title') }}</h2>
    <p class="sig-ts">{{ __('auth.invite.dead_lead') }}</p>
</div>
<a class="sig-ghost" href="{{ route('login') }}">{{ __('auth.invite.to_login') }}</a>
