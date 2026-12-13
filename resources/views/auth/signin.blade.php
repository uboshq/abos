{{--
    ⭐ ABOS-এর একমাত্র লগইন পাতা — `/login` (আর পুরনো ঠিকানা `/signin`)।

    ── আগে দুইটা দরজা ছিল ───────────────────────────────────────────────
    নতুন ব্রাউজার আগে একটা "পূর্ণ দরজা" (ওয়েলকাম পাতা, আটটা বৈশিষ্ট্য)
    দেখত, তারপর এটা। মালিক, ৭ ডিসেম্বর ২০২৬: "ওয়েলকাম পেজ যেটা আছে
    লগইন পেজের আগে যেটা আসে এই পেজটাকে টোটালি ডিলিট করে দাও" — সেটা মোছা,
    এখন সবাই প্রথম দিন থেকেই এই কার্ড দেখেন।

    ── ফর্মটা এখানে লেখা নেই ────────────────────────────────────────────
    ফর্মটা [[auth._form]]-এ।

    ── কোম্পানির ঘর নেই, আর সেটা ইচ্ছাকৃত ───────────────────────────────
    NEXUS-এর পাতায় "কোম্পানি আইডি" নামে একটা ঘর আছে; ABOS-এ নেই, আর
    কারণটা [[LoginController]]-এ লেখা: কোম্পানির নাম চাওয়া মানে **সার্ভারে
    কোন কোন প্রতিষ্ঠান আছে তা বাইরে বলে দেওয়া**। এখানে মানুষ শুধু নিজের
    পরিচয় দেন; কোম্পানি ঠিক হয় লগইনের পরে, তাঁর নিজের রেকর্ড থেকে।
--}}
<!DOCTYPE html>
{{-- ⭐ Managio-র লগইন (মালিক, ১৩ ডিসেম্বর ২০২৬, নমুনা ৯ ok — managio.ubosbd.com): login_brand = managio হলে `html.mg` — টিল জমিন,
     Managio লোগো, নিচে তিনটা সমান কাচের বাক্স; ভিতরের পর্দা ABOS-এরই ([[signin-glass.css]] html.mg) --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light" @if (config('abos.login_brand') === 'managio') class="mg" @endif
      style="{{ \App\Core\Support\Accent::styleFor(\App\Core\Support\Accent::DEFAULT) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- ⛔ আঙুল/মুখের JSON ডাকের CSRF ([[signin-passkey.js]] `post()`) — আমার ডিভাইস পাতায় কোনো ফর্ম না থাকলে (চাবি, ফোন, দুই ধাপ
         কিছুই নেই) `_token` ঘর থাকত না, আর "যোগ করুন" ৪১৯ পেত (demo-তে ধরা, ৮ ডিসেম্বর ২০২৬) --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- ⭐ আদি কর্পোরেশনের লাইভে ট্যাবে চার ফোঁটার আইকন; বাকি সবখানে ABOS-এর (মালিক, ১১ ডিসেম্বর ২০২৬; [[config/abos.php]] login_brand) --}}
    @php
        $adiBrand = config('abos.login_brand') === 'adi';
        $managio = config('abos.login_brand') === 'managio';
    @endphp
    {{-- ⭐ আদির লাইভে ট্যাবের নাম "লগইন করুন — আদি কর্পোরেশন" (মালিক, ১১ ডিসেম্বর ২০২৬ সন্ধ্যা) --}}
    <title>{{ $pageTitle ?? __('auth.sign_in') }} — {{ $managio ? 'Managio' : ($adiBrand ? __('core.brand.adi_name') : 'ABOS') }}</title>
    @if ($managio)
        {{-- ⓘ চার বিন্দু — কেবল কাজ চলার সময় নড়ে (পাতা আসছে, প্রবেশ হচ্ছে), পাতার লোগো স্থির ([[signin-watermarks.js]] bootManagioFavicon) --}}
        <link rel="icon" href="{{ asset('brand/managio/favicon.svg') }}" type="image/svg+xml" data-mg-favicon>
    @elseif ($adiBrand)
        <link rel="icon" href="{{ asset('brand/adi/favicon.ico') }}" sizes="any">
        <link rel="icon" href="{{ asset('brand/adi/adi-icon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('brand/adi/apple-touch-icon.png') }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @endif
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/css/signin-glass.css', 'resources/js/app.js'])
</head>

{{--
    জমিন হালকা, আলপনা নেই।

    ── কেন এখানে সোনা প্রায় নেই ─────────────────────────────────────────
    আলপনা আর সোনা ABOS-এর অলংকার (আগে ওয়েলকাম পাতায় ছিল)। এই পাতাটার
    পুরো কারণই "কম" — নকশা সরিয়ে দিলে যেটুকু থাকে সেটাই কাজ। তবু
    একটামাত্র সোনালি চুল-দাগ রাখা হয়েছে লোগোর নিচে: ওটুকু না থাকলে
    পাতাটা যেকোনো লগইন পাতার মতো দেখাত, ABOS-এর মতো নয়।
--}}
{{--
    ⭐ মুক্তা-সাদা জমিন — মালিকের বাছাই, ১ অক্টোবর ২০২৬ ("প্রিমিয়াম ২", নমুনার পাতা থেকে)।
    ⓘ নরম টিয়া বৃত্ত আর ABOS-এর "A" চিহ্নের হালকা জলছাপ; সবই `aria-hidden`, ক্লিক ধরে না।
    ⚠️ রংগুলো inline — নতুন CSS বানানো ছাড়াই লাইভে বসে।
--}}
{{-- ⭐ আদি কর্পোরেশনের লাইভের ডিফল্ট জমিন (মালিক, ১৪ ডিসেম্বর ২০২৬, নমুনা "ফাইনাল"): হালকা টিল, লোগোর চার ফোঁটার রঙে চারটা বল,
     নিচে তিনটা কাচের বাক্স; বলের মাপ পর্দার চওড়ার ভাগে (১৯২০-এর নমুনার অনুপাতে, ল্যাপটপে কার্ডে লাগে না); ব্র্যান্ডের জলছাপ আর বড় "A" নেই। ⓘ রংগুলো inline — নতুন CSS বিল্ড ছাড়াই লাইভে বসে; ⋮-এর বাকি জমিন আগের মতো। --}}
@php
    // ⭐ ABOS-এর নিজের লগইন (ডেমো, abos.ubosbd.com) — রয়্যাল ব্লু জমিন (মালিক, ১৪ ডিসেম্বর ২০২৬: "রয়্যাল ব্লু করো… এবার লাইভে দিয়ে দাও")
    $abosBlue = ! $managio && ! $adiBrand;
@endphp
<body class="relative min-h-dvh overflow-x-hidden" style="background: {{ $abosBlue ? '#1f47d1' : ($adiBrand ? 'linear-gradient(155deg, #2fa89c 0%, #45bcb0 55%, #62cdc2 100%)' : '#EEF5F7') }};">

    <div aria-hidden="true" class="pointer-events-none fixed inset-0 overflow-hidden" data-sig-ground>
        @if ($managio)
            {{-- ⭐ Managio-র লগইন, টিল (মালিক, ১৪ ডিসেম্বর ২০২৬: "টিল কালারটা ভালো লাগতেছে… লাইভে দিয়ে দাও"): লোগোর চার রঙের চকচকে বল,
                 আর একটা পাওয়ার-সুইচ — মাথা লাল, লগইন বাক্সের ডান-নিচের কোনা আর সবুজ বলের মাঝামাঝি। inline — নতুন CSS বিল্ড ছাড়াই বসে। --}}
            <div style="position: absolute; inset: 0; background: radial-gradient(60vw 70vh at 72% 25%, #16a394 0%, transparent 60%), linear-gradient(155deg, #0b4f49 0%, #0f766e 55%, #13867d 100%);"></div>
            @foreach ([
                ['27vw', 'left: -9.4vw; top: -12vw;', '#ff7a82, #ea1c2a 55%, #a3000c'],
                ['10.4vw', 'left: 15%; top: 53%;', '#7cc4ff, #1a7fe0 58%, #0a4f9c'],
                ['6.8vw', 'right: 27%; top: 12%;', '#fff6b0, #ffd60a 55%, #e0a800'],
                ['24.5vw', 'right: -8.3vw; bottom: -10.4vw;', '#7ef0aa, #12b45e 58%, #007a3b'],
            ] as [$mgSize, $mgAt, $mgColours])
                <div data-mg-ball style="position: absolute; width: {{ $mgSize }}; height: {{ $mgSize }}; {{ $mgAt }} border-radius: 50%;
                     background: radial-gradient(ellipse 17% 12% at 35% 24%, rgb(255 255 255 / .7), rgb(255 255 255 / 0) 100%), radial-gradient(circle at 36% 34%, {{ $mgColours }});
                     box-shadow: inset -1.2vw -1.8vw 3.5vw rgb(0 0 0 / .22), inset .6vw .9vw 1.8vw rgb(255 255 255 / .25), 0 2vw 4vw rgb(0 0 0 / .22);"></div>
            @endforeach
            <div style="position: absolute; left: 69.5vw; top: 65.5vh; width: 9.9vw; height: 9.9vw; border-radius: 50%; background: radial-gradient(circle, rgb(140 240 225 / .30), transparent 65%);"></div>
            <svg data-mg-switch viewBox="0 0 100 100" style="position: absolute; left: 70.8vw; top: 67.9vh; width: 7.3vw; height: 7.3vw;">
                <defs><linearGradient id="mg-switch-red" gradientUnits="userSpaceOnUse" x1="50" y1="8" x2="50" y2="48"><stop offset="0" stop-color="#ff5a64"/><stop offset="1" stop-color="#c4000d"/></linearGradient></defs>
                <path d="M30 24A34 34 0 1 0 70 24" fill="none" stroke="rgb(255 255 255 / .16)" stroke-width="7" stroke-linecap="round"/>
                <path d="M50 8V48" stroke="url(#mg-switch-red)" stroke-width="7" stroke-linecap="round"/>
            </svg>
            <div data-sig-pic></div>
            @include('auth._watermarks')
        @elseif ($adiBrand)
            <div data-sig-circle style="position: absolute; width: 35vw; height: 35vw; border-radius: 50%; left: -12vw; top: -15vw; opacity: .85;
                        background: radial-gradient(circle at 38% 38%, #ff5a64, #e3000f 60%, #a8000b);"></div>
            <div data-sig-circle style="position: absolute; width: 29vw; height: 29vw; border-radius: 50%; right: -10vw; bottom: -13vw; opacity: .85;
                        background: radial-gradient(circle at 40% 40%, #4aa8ff, #0072ce 65%, #00539a);"></div>
            <div data-sig-circle style="position: absolute; width: 9.5vw; height: 9.5vw; border-radius: 50%; right: 19%; top: 9%; opacity: .95;
                        background: radial-gradient(circle at 35% 35%, #fff3a0, #ffd200 60%, #e0b400); box-shadow: 0 0 60px rgb(255 210 0 / .35);"></div>
            <div data-sig-circle style="position: absolute; width: 12vw; height: 12vw; border-radius: 50%; left: 17vw; bottom: 22vh; opacity: .9;
                        background: radial-gradient(circle at 35% 35%, #4fe08f, #00a651 65%, #00803e);"></div>
            <div data-sig-pic></div>
        @elseif ($abosBlue)
            {{-- ⓘ নমুনা "১-ABOS-ডেমো-রয়্যাল-ব্লু" হুবহু: লাল উপর-বাঁয়ে, সবুজ ডানে, বেগুনি ডান-নিচে, সোনালি বল, বাঁ-নিচে রঙিন ABOS চিহ্ন।
                 বৃত্তগুলো data-sig-circle — জলছাপ লোগো এদের এড়িয়ে বসে ([[signin-watermarks.js]]); inline, তাই নতুন CSS বিল্ড লাগে না --}}
            <div style="position: absolute; inset: 0; background: radial-gradient(60vw 70vh at 72% 25%, #3d6bff 0%, transparent 60%), linear-gradient(155deg, #122f9e 0%, #1f47d1 55%, #2a5be8 100%);"></div>
            @foreach ([
                ['29vw', 'left: -9.9vw; top: -13vw;', '#ff7a82, #ea1c2a 55%, #a3000c', '0 2vw 4vw rgb(0 0 0 / .22)'],
                ['10.9vw', 'right: 15%; top: 47%;', '#7ef0aa, #12b45e 58%, #007a3b', '0 2vw 4vw rgb(0 0 0 / .22)'],
                ['25vw', 'right: -8.3vw; bottom: -10.4vw;', '#d9a8ff, #9b30ff 50%, #5b0fa8', '0 0 3vw rgb(155 48 255 / .35)'],
                ['6.25vw', 'right: 24%; top: 11%;', '#ffe9a8, #f2b632 52%, #b8780a', '0 0 3.6vw rgb(242 182 50 / .55)'],
                ['2.4vw', 'left: 31%; top: 17%;', '#ffe9a8, #f2b632 52%, #b8780a', '0 0 2vw rgb(242 182 50 / .5)'],
            ] as [$bSize, $bAt, $bColours, $bGlow])
                <div data-sig-circle style="position: absolute; width: {{ $bSize }}; height: {{ $bSize }}; {{ $bAt }} border-radius: 50%;
                     background: radial-gradient(ellipse 17% 12% at 35% 24%, rgb(255 255 255 / .7), rgb(255 255 255 / 0) 100%), radial-gradient(circle at 36% 34%, {{ $bColours }});
                     box-shadow: inset -1vw -1.5vw 3vw rgb(0 0 0 / .25), inset .5vw .7vw 1.6vw rgb(255 255 255 / .25), {{ $bGlow }};"></div>
            @endforeach
            <img data-sig-big src="{{ asset('brand/abos-icon-transparent.png') }}" alt=""
                 style="position: absolute; width: 13vw; height: auto; left: 3.6vw; bottom: calc(150px + 1vw); filter: drop-shadow(0 1vw 2vw rgb(0 0 0 / .45)) drop-shadow(0 0 2vw rgb(160 190 255 / .45));">
            <div data-sig-pic></div>
            @include('auth._watermarks')
        @else
        <div data-sig-circle style="position: absolute; width: 640px; height: 640px; border-radius: 50%; left: -200px; top: -260px; opacity: .55;
                    background: radial-gradient(circle at 35% 35%, #BFF0F8, #8EDCEA 60%, #6CCBDD);"></div>
        <div data-sig-circle style="position: absolute; width: 520px; height: 520px; border-radius: 50%; right: -170px; bottom: -230px; opacity: .7;
                    background: radial-gradient(circle at 40% 40%, #D3F4EC, #A7E3D6);"></div>
        <div data-sig-circle style="position: absolute; width: 170px; height: 170px; border-radius: 50%; right: 18%; top: 9%; opacity: .8; background: #CFEFF5;"></div>
        <img data-sig-big src="{{ asset('brand/abos-icon-transparent.png') }}" alt=""
             style="position: absolute; width: 520px; max-width: 90vw; height: auto; left: 4%; bottom: -120px; opacity: .07; transform: rotate(-12deg);">
        {{-- ⭐ ছবির পটভূমি (⋮ থেকে বাছলে) আর মালিকের সব প্রতিষ্ঠানের জলছাপ — মালিক, ২ ডিসেম্বর ২০২৬ --}}
        <div data-sig-pic></div>
        @include('auth._watermarks')
        @endif
    </div>
    {{-- ⓘ কার্ডের কাচের বাঁকানো আলো — নমুনার একই লেন্স (কেবল Chromium; বাকিতে কেবল ঝাপসা) --}}
    <svg width="0" height="0" aria-hidden="true" style="position: absolute">
        <filter id="sig-lens" x="0" y="0" width="100%" height="100%" color-interpolation-filters="sRGB">
            <feTurbulence type="fractalNoise" baseFrequency="0.004 0.006" numOctaves="1" seed="3" result="n"/>
            <feGaussianBlur in="n" stdDeviation="6" result="nb"/>
            <feDisplacementMap id="sig-lens-map" in="SourceGraphic" in2="nb" scale="60" xChannelSelector="R" yChannelSelector="G"/>
        </filter>
    </svg>

    {{-- ⭐ সরু, ছোট বাক্স — মালিকের দেখানো নমুনার মাপে (৩১ অক্টোবর ২০২৬: "slim cuto ekta box … rounde e golden base") --}}
    {{-- ⓘ "আমার ডিভাইস ও লগইন" (নমুনা, পর্দা ২৭) একই জমিনে চওড়া বোর্ড — কার্ড, লোগো, পাদটীকা ছাড়া --}}
    {{-- ⓘ চওড়া বোর্ড (আমার ডিভাইস) ফোনে পর্দার চেয়ে লম্বা, তাই উপর থেকে শুরু হয় — ৩৭৫-এ উপরের ভাসমান বোতাম (সচল, English, ⋮; নিচ ৬০px)
         শিরোনাম ঢেকে দিত (demo gate, ৯ ডিসেম্বর ২০২৬); তাই সেখানে উপরে ৮০px, sm থেকে আগের মতো ৪০px --}}
    <div class="relative mx-auto flex min-h-dvh w-full flex-col justify-center px-4 py-10 {{ ($wide ?? false) ? 'pt-20 sm:pt-10' : '' }}" style="max-width: {{ ($wide ?? false) ? '1032px' : '420px' }};">

        {{-- সার্ভার চলছে কিনা — বাক্সের বাইরে, পাতার উপরে বাঁয়ে (মালিক, ৩১ অক্টোবর ২০২৬: "sochol cinnota boxer bahire nupore bampase daw");
             বাক্সটা তাতে আরও ছোট --}}
        <div data-sig-corner style="position: fixed; top: 16px; inset-inline-start: 16px;"
             class="flex min-h-(--spacing-touch) items-center gap-1.5 rounded-(--radius-field) border border-(--color-border)
                    bg-(--color-surface-card) px-3 text-xs text-(--color-ink-muted)">
            <span class="size-2 rounded-full bg-(--color-success)" aria-hidden="true"></span>
            {{ __('core.status_bar.operational') }}
        </div>

        {{-- ভাষা — কোণে, কারণ এটা পাতার কাজ নয়, পাতার সেটিং --}}
        {{-- ⭐ ভাষার পাশে ⋮ — পর্দার সব সেটিং এর ভিতরে, পর্দায় আলগা কিছু নয় (মালিক, ২ ডিসেম্বর ২০২৬) --}}
        <div data-sig-corner style="position: fixed; top: 16px; inset-inline-end: 16px;" class="flex items-center gap-1.5">
            <a href="?locale={{ app()->getLocale() === 'bn' ? 'en' : 'bn' }}"
               class="flex min-h-(--spacing-touch) items-center rounded-(--radius-field)
                      border border-(--color-border) bg-(--color-surface-card) px-3 text-xs
                      text-(--color-ink-muted) transition-colors hover:text-(--color-ink)">
                <x-ui.icon name="globe" :size="14" class="me-1.5" />
                {{ app()->getLocale() === 'bn' ? 'English' : 'বাংলা' }}
            </a>
            <button type="button" data-sig-more aria-expanded="false" aria-controls="sig-sheet" aria-label="{{ __('glass.screen_settings') }}"
                    class="grid min-h-(--spacing-touch) w-(--spacing-touch) place-items-center rounded-(--radius-field)
                           border border-(--color-border) bg-(--color-surface-card) text-lg font-bold text-(--color-ink-muted) hover:text-(--color-ink)">⋮</button>
        </div>

        <div id="sig-sheet" data-sig-sheet class="sig-sheet" hidden role="dialog" aria-label="{{ __('glass.screen_settings') }}">
            <h3>{{ __('glass.wall') }}</h3>
            <div class="sig-grounds">
                <button type="button" data-ground="abos" data-src="" data-dark="0" aria-pressed="true" aria-label="ABOS"
                        style="background-image: radial-gradient(circle at 30% 30%, #BFF0F8, #6CCBDD 45%, #EEF5F7 46%, #EEF5F7)"></button>
                @foreach (\App\Core\Support\GlassWalls::all() as $key => $wall)
                    <button type="button" data-ground="{{ $key }}" data-src="{{ asset('looks/glass/'.$wall['file']) }}" data-dark="{{ $wall['light'] ? '0' : '1' }}"
                            aria-pressed="false" aria-label="{{ $wall['label'] }}" title="{{ $wall['label'] }}"
                            style="background-image: url('{{ asset('looks/glass/'.$wall['file']) }}')"></button>
                @endforeach
            </div>
            <h3>{{ __('glass.title') }}</h3>
            @foreach (['t' => ['transparency', 0, 100], 'b' => ['blur', 0, 40], 's' => ['gloss', 0, 100], 'r' => ['lens', 0, 120]] as $key => [$label, $min, $max])
                <label>{{ __('glass.'.$label) }} <input type="range" name="{{ $key }}" min="{{ $min }}" max="{{ $max }}" step="1"></label>
            @endforeach
            <div class="sig-presets">
                @if ($managio)
                    {{-- ⓘ Managio-র চার ধাপ (নমুনা ৫, মালিক ১৩ ডিসেম্বর ২০২৬) --}}
                    @foreach (['mg1' => 'clearest', 'mg2' => 'clear', 'mg3' => 'medium', 'mg4' => 'dense'] as $key => $label)
                        <button type="button" data-preset="{{ $key }}" aria-pressed="false">{{ __('glass.preset_mg_'.$label) }}</button>
                    @endforeach
                @else
                <button type="button" data-preset="max" aria-pressed="false">{{ __('glass.preset_max') }}</button>
                <button type="button" data-preset="site" aria-pressed="false">{{ __('glass.preset_site') }}</button>
                <button type="button" data-preset="frost" aria-pressed="false">{{ __('glass.preset_frosted') }}</button>
                @endif
            </div>
        </div>

        {{-- ⭐ সাদা কার্ড, চারদিকে সোনালি ঢালের গোল পাড় — লোগো, সম্ভাষণ, ফর্ম আর পাদটীকা সব এক বাক্সে।
             ⓘ ঘরের উচ্চতা এখানেই একটু ছোট (৪০px) — `--spacing-field` কেবল এই বাক্সে; ফর্মটা `/login`-এর সাথে একই। --}}
        {{-- ⭐ কার্ড এখন univer.com.bd-এর কাচ — বদলানো যায় ⋮ থেকে; শুরুতে সবচেয়ে স্বচ্ছ (মালিক, ২ ডিসেম্বর ২০২৬; [[signin-glass.css]]) --}}
        @if ($wide ?? false)
            <main>@include('auth._card')</main>
        @else
        {{-- ⭐ ABOS রয়্যাল ব্লু: নমুনার মতো হালকা সাদাটে কাচ আর নীল ঝোঁক — স্বচ্ছ কাচ নীল জমিনে নীল হয়ে লেখা ডুবিয়ে দিত (ডেমো, ১৪ ডিসেম্বর ২০২৬) --}}
        <div class="sig-card px-6 pb-5 pt-6" data-sig-card style="--spacing-field: 2.5rem;@if ($abosBlue) background: linear-gradient(160deg, rgb(255 255 255 / .86) 0%, rgb(222 230 255 / .80) 100%); --sig-accent: #1f47d1; --sig-accent-soft: #dfe7ff;@endif">

        {{-- ব্র্যান্ড — পুরো লকআপ, তারপর সম্ভাষণ --}}
        <div class="mb-3 text-center">
            {{-- ⭐ লোগো এখন শুধু লোগো — লিংক নয় (মালিক, ৭ ডিসেম্বর ২০২৬: ওয়েলকাম পেজ মোছা; আগে এটা `?full` দিয়ে সেই পাতায় নিত) --}}
            <div class="mx-auto block w-fit">
                @if ($managio)
                    {{-- ⭐ Managio: চার বিন্দু + নাম, নিচে নামের অক্ষর বরাবর চার রঙের স্লোগান --}}
                    <div class="mg-brand">
                        <svg class="mg-dots" viewBox="0 0 98 98" aria-hidden="true"><circle cx="25.5" cy="25.5" r="19" fill="#E3000F"/><circle cx="71.5" cy="25.5" r="19" fill="#0072CE"/><circle cx="25.5" cy="71.5" r="19" fill="#00A651"/><circle cx="71.5" cy="71.5" r="19" fill="#FFF201"/></svg>
                        {{-- ⓘ `?v=` — Cloudflare ছবিটা ৭ দিন ধরে রাখে; ফাইনাল লোগো (মালিক, ১৩ ডিসেম্বর ২০২৬) বদলালে এই চিহ্নও বদলাতে হবে --}}
                        <img src="{{ asset('brand/managio/managio-wordmark.png') }}?v=final-13dec" alt="Managio" width="600" height="98">
                        <p class="mg-tag" lang="en"><span class="w1">Manage</span><span class="w2">Your</span><span class="w3">Entire</span><span class="w4">Business.</span><em>Simply.</em></p>
                    </div>
                @elseif ($adiBrand)
                    {{-- ⭐ আদি কর্পোরেশনের লাইভ: মালিকের ফাইনাল লোগো (Fredoka SemiBold, i-এর মাথায় চার ফোঁটা; ১১ ডিসেম্বর ২০২৬);
                         কালো দেয়ালে সাদা লেখার রূপটা ([[signin-glass.css]] html.sig-dark) --}}
                    <img src="{{ asset('brand/adi/adi-corporation.svg') }}" alt="Adi Corporation" width="742" height="129"
                         class="sig-adi-logo sig-adi-logo--ink" style="height: 48px; width: auto;" data-adi-logo>
                    <img src="{{ asset('brand/adi/adi-corporation-white.svg') }}" alt="" aria-hidden="true" width="742" height="129"
                         class="sig-adi-logo sig-adi-logo--white" style="height: 48px; width: auto;">
                @else
                    {{-- ⭐ জীবন্ত লোগো — দশটা নড়াচড়া এলোমেলো ক্রমে (মালিক, ১ নভেম্বর ২০২৬) --}}
                    <x-brand.live-logo style="width: {{ $abosBlue ? '232px' : '132px' }};" />
                @endif
            </div>

            @php
                /*
                 * সম্ভাষণটা সার্ভারে ঠিক হয়, ব্রাউজারে নয়।
                 *
                 * ব্রাউজারের ঘড়ি ব্যবহারকারীর নিজের, আর সেটা যেকোনো কিছু
                 * হতে পারে। অ্যাপটা ঢাকার ঘড়িতে চলে (Asia/Dhaka), আর
                 * বাকি সব তারিখও সেই ঘড়িতেই — সম্ভাষণ আলাদা হলে একই
                 * পাতায় দুইটা সময় থাকত।
                 */
                $hour = (int) now()->format('G');
                $part = $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening');
                $greeting = __('auth.greeting.' . $part);
                $words = explode(' ', $greeting, 2);
            @endphp

            <p class="mt-3 font-semibold" style="font-size: 17px; line-height: 1.3; color: #0B2A31;">
                {{ $greeting }}
            </p>
            <p class="text-xs" style="color: #5B7B83;">{{ __('auth.awaits_you') }}</p>
        </div>

        {{-- ফর্ম — পাতার আসল কাজ, তাই <main> --}}
        <main>
            <div data-card-body>

                {{-- ⭐ কার্ডের ভিতরটা অবস্থা ধরে — লগইন, তালা, দ্বিতীয় ধাপ, পাসওয়ার্ড ভুলে গেছি (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬; [[auth._card]]) --}}
                @include('auth._card')
            </div>

            {{--
                ⭐ আঙুল বা মুখ মিলে গেলে — "স্বাগতম", "ড্যাশবোর্ড খুলছে…", শেষ প্রবেশ আর "এটা আমি নই" (নমুনা, পর্দা ১৯)।
                ⓘ সার্ভারের উত্তর থেকে ভরে [[signin-passkey.js]] (`showSignedIn`), কার্ডের ভিতরটা লুকিয়ে; দেড় সেকেন্ড পরে পাতা।
                "এটা আমি নই" — আমার ডিভাইস পাতায়, সতর্কবার্তাসহ (`?not_me=1`)।
            --}}
            <div class="sig-okstate" data-passkey-in hidden>
                <div class="sig-tick" aria-hidden="true">✓</div>
                <h2 class="sig-tt" data-in-welcome role="status"></h2>
                <p class="sig-ts">{{ __('auth.card.opening') }}</p>
                <p class="sig-last" data-in-last-box hidden>
                    {{ __('auth.card.last_sign_in') }} <span data-in-last></span><br>
                    <a href="{{ route('me.devices', ['not_me' => 1]) }}" class="sig-link sig-link--warn" data-in-not-me>{{ __('auth.card.not_me') }}</a>
                </p>
            </div>
        </main>

        {{--
            পাদটীকা — কে বানাল, কার নামে, আর কোন সংস্করণ।

            কার্ডের নিচে। তিনটাই থাকতে হবে — সংস্করণটা সবচেয়ে বেশি কাজে লাগে
            যখন কেউ ফোন থেকে সমস্যার কথা বলেন।
        --}}
        {{--
            পাদটীকা এখন একটা তলের উপর, কার্ডের সমান চওড়া।

            ── কেন বাক্স (২ সেপ্টেম্বর ২০২৬) ────────────────────────────
            আগে লেখাগুলো খোলা জমিনে ভাসত, আর কার্ডের নিচে চার লাইন ধূসর
            লেখা **পাতা শেষ হওয়ার পর ফেলে রাখা কিছু** মনে হত। একই
            প্রস্থের একটা তল দিলে ওগুলো নকশার অংশ হয়ে যায় — কার্ড আর
            পাদটীকা একই কলামে দাঁড়ায়।

            তলটা `surface-card` নয়, `surface-muted` — নাহলে দুইটা সাদা
            বাক্স পাশাপাশি বসত আর চোখ ঠিক করতে পারত না **কোনটায় কাজ**।
        --}}
        <footer class="mt-4 border-t border-(--color-border) pt-3" @if ($adiBrand || $managio || $abosBlue) data-sig-foot-narrow @endif>
            <div class="text-center text-2xs text-(--color-ink-muted)">

                @include('auth._signature')
            </div>
        </footer>
        </div>
        @if ($managio)
            {{-- ⭐ Managio: তিনটা সমান কাচের বাক্স — চওড়া পর্দায় একদম নিচে বাঁ-মাঝ-ডান, ফোনে কার্ডের নিচে একটার নিচে একটা --}}
            <div class="mg-boxes" data-sig-corner>@include('auth._managio-boxes')</div>
        @endif
        @endif
    </div>
    @if (($adiBrand || $abosBlue) && ! ($wide ?? false))
        {{-- ⭐ আদি কর্পোরেশনের লাইভ, চওড়া পর্দা (≥১২০০px): পাদটীকা কার্ড থেকে দুই কোণে — ডান-নিচে "Powered by … / Developed by",
             বাঁ-নিচে সংস্করণ আর তারিখ; মোবাইল-ট্যাবলেটে এটা লুকানো আর কার্ডের ভিতরের পাদটীকাই দেখা যায় — দুটোর একটাই কোনো সময় দেখা যায়
             (মালিক, ১১ ডিসেম্বর ২০২৬, নমুনা ok)। ⚠️ কার্ডের বাইরে, কারণ কার্ডের backdrop-filter ভিতরের position:fixed-কে কার্ডেই আটকায়। --}}
        {{-- ⓘ ABOS রয়্যাল ব্লু: কোণের কাচ কার্ডের মতো হালকা সাদাটে (--gf = কাচের সাদা ভরাট) — স্বচ্ছ কাচ নীলে ডুবে লেখা পড়া যেত না --}}
        <div class="sig-corners text-2xs text-(--color-ink-muted)" data-sig-corners @if ($abosBlue) style="--gf: 4.2;" @endif>
            @include('auth._signature', ['split' => true])
            {{-- ⭐ মাঝের বাক্স — "A product of" UBOS, নিচে পুরো নাম (আদির ফাইনাল নমুনা, ১৪ ডিসেম্বর ২০২৬); দুই কোণের বাক্সের একই কাচ --}}
            <div class="sig-corner-box" lang="en" style="left: 50%; transform: translateX(-50%); align-items: center; text-align: center; gap: 4px;">
                <p style="display: flex; align-items: center; gap: 10px; white-space: nowrap; font-size: 13px;">A product of
                    <img src="{{ asset('brand/ubos.png') }}" alt="UBOS" style="height: 30px; width: auto;"></p>
                <p style="font-size: 13px; font-weight: 600; letter-spacing: .3px; color: {{ $abosBlue ? '#1f47d1' : '#115e59' }}; white-space: nowrap;">Univer Business Operating System</p>
            </div>
        </div>
    @endif
    {{-- ⭐ লোড হওয়ার পর্দা — পাতা বদলাতে দেরি হলে পুরো জীবন্ত লোগো (মালিক, ১ নভেম্বর ২০২৬: "loding eo Abos er full logo bosbe") --}}
    <div data-abos-loading class="abos-loading" aria-hidden="true"><x-brand.live-logo /></div>
</body>
</html>
