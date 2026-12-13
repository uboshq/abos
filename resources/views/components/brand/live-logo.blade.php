@props(['class' => '', 'iconOnly' => false])
{{--
    ⭐ জীবন্ত ABOS লোগো — A, সোনালি বিন্দু আর "abos", দশটা নড়াচড়া এলোমেলো ক্রমে বিরতি ছাড়া (মালিক, ১ নভেম্বর ২০২৬)।
    ⓘ ছবি `public/brand/live/`-এ, স্তর আলাদা (A, বিন্দু, চারটা অক্ষর) যাতে আলাদা নড়ে; নড়াচড়া [[live-logo.css]], ক্রম [[live-logo.js]]।
    ⓘ পর্দা-পাঠকের কাছে কেবল "ABOS" — ছবিগুলো সব `alt=""`।
--}}
{{-- ⓘ `icon-only` — কেবল A আর সোনালি বল, নড়াচড়া একই (বলের লাফ, ঝলক); রেলের হোম বোতামে (মালিক, ১৩ নভেম্বর ২০২৬:
     "মডিউল বারে হোম বাটনে … নতুন আইকনের বলটা হচ্ছে গোল্ডেন, এই বলটা দিয়ে এটাও জীবন্ত করা কথা ছিল") --}}
{{-- ⭐ Managio-তে ভিতরের সব জায়গায় Managio-র চিহ্ন — চার বিন্দু, পুরোটায় সাথে নাম (মালিক, ১৪ ডিসেম্বর ২০২৬: "এবছর লোগোগুলো চেঞ্জ করে
     ম্যানেজিও লোগো বসাও, ম্যানেজিও আইকন বসাও")। ⓘ একটা component-এই, তাই রেল, উপরের বার, পাদটীকা, কাউন্টার আর লোড-পর্দা একসাথে বদলায়;
     মাপ ডাকার জায়গার class থেকে (h-[…]), না দিলে লোড-পর্দার ৬৪px। ⓘ `?v=` — Cloudflare ছবি ৭ দিন রাখে। --}}
@if (config('abos.login_brand') === 'managio')
<span data-managio-mark role="img" aria-label="Managio" {{ $attributes->merge(['class' => 'inline-flex items-center gap-[.35em] '.$class]) }}@if ($class === '') style="height: 64px"@endif>
    <svg viewBox="0 0 98 98" aria-hidden="true" style="height: 100%; width: auto; flex: none;"><circle cx="25.5" cy="25.5" r="19" fill="#E3000F"/><circle cx="71.5" cy="25.5" r="19" fill="#0072CE"/><circle cx="25.5" cy="71.5" r="19" fill="#00A651"/><circle cx="71.5" cy="71.5" r="19" fill="#FFF201"/></svg>
    @if (! $iconOnly)
        <img src="{{ asset('brand/managio/managio-wordmark.png') }}?v=final-13dec" alt="" style="height: 62%; width: auto;">
    @endif
</span>
@else
<span data-abos-live role="img" aria-label="ABOS" {{ $attributes->merge(['class' => 'abos-live '.($iconOnly ? 'abos-live-icon ' : '').$class]) }}>
    <span class="lv-icon">
        <img class="lv-a" src="{{ asset('brand/live/a.png') }}" alt="">
        <img class="lv-d" src="{{ asset('brand/live/dot.png') }}" alt="">
    </span>
    @if (! $iconOnly)
    <span class="lv-word">
        @foreach (['a', 'b', 'o', 's'] as $letter)
            <img class="lv-l lv-l{{ $letter }}" src="{{ asset('brand/live/l-'.$letter.'.png') }}" alt="">
        @endforeach
    </span>
    <i class="lv-line" aria-hidden="true"></i>
    @endif
    <i class="lv-sheen" aria-hidden="true"></i>
</span>
@endif
