{{--
    ⭐ Copilot's mark in ABOS's own looks — the two stars, living (owner, 7 Dec 2026: "সব জায়গায় কমন এই দুইটা তারাই থাকবে,
    আর কোনো এর যে আগে ছবিটা ছিল এটা থাকবে না")। A big four-point star and a small one at its upper right — the very stars the
    owner chose on 3 Dec ("উপর দিয়ে আরেকটা তারা দাও, ডান পাশের উপরে" → "ok etai bosaw") and put on the ABOS bar on 6 Dec.
    ⛔ The old "Ai" mark (21 Nov) is gone from every look.

    Living: the colours flow blue → purple → pink, the big star breathes, the small one twinkles. "Thinking" (busy) = the
    same at twice the speed. Reduce motion = still. ⛔ No background — no disc, no tile.

    ⓘ Colours and motion live in [[resources/css/ai-mark.css]], not here (EveryScreenObeysTheThemeTest).
    ⓘ No style attribute and no SMIL: the page's CSP refuses inline styles, and SMIL cannot be stopped for reduce-motion.
    ⓘ ABOS's own looks draw it ([[AiMark::shows()]]); copied looks keep their own vendor's AI mark.

    @param $size  pixels (width = height)
    @param $busy  true → "thinking". With Alpine, bind `x-bind:data-ai-busy="busy"`.
--}}
@props(['size' => 24, 'busy' => false])
@php
    // ⓘ each instance its own gradient — two marks on one page never share (or lose) a gradient
    $id = 'aim-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10));
@endphp
<svg viewBox="0 0 48 48" width="{{ $size }}" height="{{ $size }}" aria-hidden="true" focusable="false" data-ai-mark
     @if ($busy) data-ai-busy @endif
     {{ $attributes->class('ai-mark') }}>
    <defs>
        <linearGradient id="{{ $id }}" x1="0" y1="0" x2="1" y2="1">
            <stop class="ai-mark-c1" offset="0"/><stop class="ai-mark-c2" offset=".5"/><stop class="ai-mark-c3" offset="1"/>
        </linearGradient>
    </defs>
    <g transform="scale(2)" fill="url(#{{ $id }})">
        <g class="ai-mark-big"><path transform="translate(-.6 3) scale(.84)" d="M12 1.8c.7 5.4 3.4 8.1 8.8 8.8.5.06.5.74 0 .8-5.4.7-8.1 3.4-8.8 8.8-.06.5-.74.5-.8 0-.7-5.4-3.4-8.1-8.8-8.8-.5-.06-.5-.74 0-.8 5.4-.7 8.1-3.4 8.8-8.8.06-.5.74-.5.8 0Z"/></g>
        <path class="ai-mark-small" d="M19.6 1.2c.26 2 1.26 3 3.26 3.26.2.03.2.3 0 .33-2 .26-3 1.26-3.26 3.26-.03.2-.3.2-.33 0-.26-2-1.26-3-3.26-3.26-.2-.03-.2-.3 0-.33 2-.26 3-1.26 3.26-3.26.03-.2.3-.2.33 0Z"/>
    </g>
</svg>
