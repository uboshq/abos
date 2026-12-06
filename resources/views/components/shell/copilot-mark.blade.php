{{--
    ⭐ কোপাইলটের জীবন্ত মগজ — মালিকের "ঘ" (১২ নভেম্বর ২০২৬; নমুনা Ve4fMPX3g6ksYwUSyDG99o): ঘোরা রঙের আংটি, ভেতরে রং-বদলানো মগজ
    যা আলতো শ্বাস নেয়, আর মগজের ভাঁজে আলোর বিন্দু ছোটে। রং আর নড়াচড়া [[copilot-quick.css]]-এ; রঙের ঢাল (`#cq-grad`) পাতায় একবার,
    [[x-shell.copilot-button]]-এ।
    @param $size  bare (উপরের বার — আংটি ছাড়া, মালিক ১২ নভেম্বর) | sm (উত্তরের পাশে) | lg (জিজ্ঞাসার মাথায়)
--}}
@props(['size' => 'sm'])
@php
    $left = 'M9 4.5A2.5 2.5 0 0 0 6.5 7v.2A2.8 2.8 0 0 0 4.5 10a2.8 2.8 0 0 0 .8 2 2.8 2.8 0 0 0-.8 2 2.8 2.8 0 0 0 2 2.7v.3a2.5 2.5 0 0 0 4.5 1.5V6';
    $right = 'M15 4.5A2.5 2.5 0 0 1 17.5 7v.2a2.8 2.8 0 0 1 2 2.8 2.8 2.8 0 0 1-.8 2 2.8 2.8 0 0 1 .8 2 2.8 2.8 0 0 1-2 2.7v.3a2.5 2.5 0 0 1-4.5 1.5V6';
@endphp
{{-- ⭐ `star` — কেবল দুই তারা, মগজ নেই: ABOS রূপের উপরের বার (মালিক, ৬ ডিসেম্বর ২০২৬ রাত: "কোপাইলটের আইকনটা পাল্টাইয়া দুইটা তারা
     দেওয়া যে আইকনটা করা আছে এটা দিবা")। মগজ পাতায় পাঠিয়ে CSS-এ লুকানো নয় — বোতামে পুরোনো মগজ থাকাই চলে না ([[CopilotAiMarkOnlyInAbosLooksTest]])। --}}
@if ($size === 'star')
<span {{ $attributes->merge(['class' => 'cq-star-mark']) }} aria-hidden="true">
    <svg class="cq-star" viewBox="0 0 24 24">
        <path fill="url(#cq-star-grad)" transform="translate(-.6 3) scale(.84)" d="M12 1.8c.7 5.4 3.4 8.1 8.8 8.8.5.06.5.74 0 .8-5.4.7-8.1 3.4-8.8 8.8-.06.5-.74.5-.8 0-.7-5.4-3.4-8.1-8.8-8.8-.5-.06-.5-.74 0-.8 5.4-.7 8.1-3.4 8.8-8.8.06-.5.74-.5.8 0Z"/>
        <path class="cq-star-small" fill="url(#cq-star-grad)" d="M19.6 1.2c.26 2 1.26 3 3.26 3.26.2.03.2.3 0 .33-2 .26-3 1.26-3.26 3.26-.03.2-.3.2-.33 0-.26-2-1.26-3-3.26-3.26-.2-.03-.2-.3 0-.33 2-.26 3-1.26 3.26-3.26.03-.2.3-.2.33 0Z"/>
    </svg>
</span>
@else
<span {{ $attributes->merge(['class' => 'cq-orb-mark'.(in_array($size, ['lg', 'bare'], true) ? ' '.$size : '')]) }} aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="url(#cq-grad)" stroke-width="{{ $size === 'lg' ? '1.8' : '2.1' }}" stroke-linecap="round" stroke-linejoin="round">
        <path d="{{ $left }}A2.5 2.5 0 0 0 9 4.5zM{{ substr($right, 1) }}A2.5 2.5 0 0 1 15 4.5zM9 9.5H7.5M16.5 9.5H15M9 14H8M16 14h-1"/>
        <circle class="cq-spark cq-spark-a" r="1.2" stroke="none"><animateMotion dur="2.4s" repeatCount="indefinite" path="{{ $left }}"/></circle>
        <circle class="cq-spark cq-spark-b" r="1.2" stroke="none"><animateMotion dur="2.4s" begin="1.2s" repeatCount="indefinite" path="{{ $right }}"/></circle>
    </svg>
    {{-- ⭐ নতুন কোপাইলট চিহ্ন — বড় চার কোণার তারা, ডান পাশের উপরে ছোট তারা (মালিক, ৩ ডিসেম্বর ২০২৬: নমুনা ২-এ "উপর দিয়ে আরেকটা তারা দাও,
         ডান পাশের উপরে" → "ok etai bosaw")। কেবল Glass আর Material রূপে দেখা যায় (glass-look.css / material-look.css);
         ABOS-এর নিজের তিন রূপে আগের মগজই থাকে (দেয়ালের ছবি অপরিবর্তিত)। রং CSS-এর ঢাল #cq-star-grad থেকে ([[x-shell.copilot-button]])। --}}
    <svg class="cq-star" viewBox="0 0 24 24">
        <path fill="url(#cq-star-grad)" transform="translate(-.6 3) scale(.84)" d="M12 1.8c.7 5.4 3.4 8.1 8.8 8.8.5.06.5.74 0 .8-5.4.7-8.1 3.4-8.8 8.8-.06.5-.74.5-.8 0-.7-5.4-3.4-8.1-8.8-8.8-.5-.06-.5-.74 0-.8 5.4-.7 8.1-3.4 8.8-8.8.06-.5.74-.5.8 0Z"/>
        <path class="cq-star-small" fill="url(#cq-star-grad)" d="M19.6 1.2c.26 2 1.26 3 3.26 3.26.2.03.2.3 0 .33-2 .26-3 1.26-3.26 3.26-.03.2-.3.2-.33 0-.26-2-1.26-3-3.26-3.26-.2-.03-.2-.3 0-.33 2-.26 3-1.26 3.26-3.26.03-.2.3-.2.33 0Z"/>
    </svg>
</span>
@endif
