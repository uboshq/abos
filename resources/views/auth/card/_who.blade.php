{{--
    ⭐ পাসওয়ার্ডের পরের ধাপে কে — নাম, টাইপ করা পরিচয় আর "বদলান" (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১২ ও ১৩)।
    ⛔ নাম দেখানো নিরাপদ: পাসওয়ার্ড মেলার পরেই এই সারি। "বদলান" অপেক্ষা মোছে ([[LoginController::restart()]])।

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
