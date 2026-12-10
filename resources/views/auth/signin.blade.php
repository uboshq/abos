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
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light"
      style="{{ \App\Core\Support\Accent::styleFor(\App\Core\Support\Accent::DEFAULT) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- ⛔ আঙুল/মুখের JSON ডাকের CSRF ([[signin-passkey.js]] `post()`) — আমার ডিভাইস পাতায় কোনো ফর্ম না থাকলে (চাবি, ফোন, দুই ধাপ
         কিছুই নেই) `_token` ঘর থাকত না, আর "যোগ করুন" ৪১৯ পেত (demo-তে ধরা, ৮ ডিসেম্বর ২০২৬) --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle ?? __('auth.sign_in') }} — ABOS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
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
<body class="relative min-h-dvh overflow-x-hidden" style="background: #EEF5F7;">

    <div aria-hidden="true" class="pointer-events-none fixed inset-0 overflow-hidden" data-sig-ground>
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
                <button type="button" data-preset="max" aria-pressed="false">{{ __('glass.preset_max') }}</button>
                <button type="button" data-preset="site" aria-pressed="false">{{ __('glass.preset_site') }}</button>
                <button type="button" data-preset="frost" aria-pressed="false">{{ __('glass.preset_frosted') }}</button>
            </div>
        </div>

        {{-- ⭐ সাদা কার্ড, চারদিকে সোনালি ঢালের গোল পাড় — লোগো, সম্ভাষণ, ফর্ম আর পাদটীকা সব এক বাক্সে।
             ⓘ ঘরের উচ্চতা এখানেই একটু ছোট (৪০px) — `--spacing-field` কেবল এই বাক্সে; ফর্মটা `/login`-এর সাথে একই। --}}
        {{-- ⭐ কার্ড এখন univer.com.bd-এর কাচ — বদলানো যায় ⋮ থেকে; শুরুতে সবচেয়ে স্বচ্ছ (মালিক, ২ ডিসেম্বর ২০২৬; [[signin-glass.css]]) --}}
        @if ($wide ?? false)
            <main>@include('auth._card')</main>
        @else
        <div class="sig-card px-6 pb-5 pt-6" data-sig-card style="--spacing-field: 2.5rem;">

        {{-- ব্র্যান্ড — পুরো লকআপ, তারপর সম্ভাষণ --}}
        <div class="mb-3 text-center">
            {{-- ⭐ লোগো এখন শুধু লোগো — লিংক নয় (মালিক, ৭ ডিসেম্বর ২০২৬: ওয়েলকাম পেজ মোছা; আগে এটা `?full` দিয়ে সেই পাতায় নিত) --}}
            <div class="mx-auto block w-fit">
                {{-- ⭐ জীবন্ত লোগো — দশটা নড়াচড়া এলোমেলো ক্রমে (মালিক, ১ নভেম্বর ২০২৬) --}}
                <x-brand.live-logo style="width: 132px;" />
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
        <footer class="mt-4 border-t border-(--color-border) pt-3">
            <div class="text-center text-2xs text-(--color-ink-muted)">

                {{--
                    UNIVER-এর লকআপ — চিহ্ন বাঁয়ে, নাম আর স্লোগান ডানে।

                    ── কেন গঠনটা বদলাল ──────────────────────────────
                    আগে তিনটা জিনিস এক সারিতে ছিল আর স্লোগানটা পুরো
                    সারির নিচে মাঝখানে — অর্থাৎ স্লোগানটা "Powered by"
                    কথাটারও নিচে পড়ত, যেন ওটা ABOS-এর স্লোগান।
                    **কিন্তু "Empowering Tomorrow" UNIVER-এর কথা**, তাই
                    ওটা UNIVER-এর নামের নিচেই বসতে হবে, আর নামের বাঁ
                    কিনারায় মিলে — মালিকের পাঠানো ছবিটা ঠিক তাই।

                    `items-center` চিহ্নটাকে দুই লাইনের ব্লকের মাঝ
                    বরাবর রাখে; `text-start` ব্লকটাকে বাঁয়ে মেলায়,
                    বাইরের `text-center` থাকা সত্ত্বেও।
                --}}
                <div class="flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <span>{{ __('core.brand.powered_by') }}</span>

                    {{-- aria-hidden — নামটা পাশেই লেখা, পর্দা-পাঠক
                         যেন একই কথা দুবার না বলে --}}
                    <img src="{{ asset('brand/univer-mark.png') }}" alt="" aria-hidden="true"
                         class="size-9 shrink-0 object-contain">

                    {{-- ⭐ "Empowering Tomorrow" সোনালি, নামের ঠিক সমান চওড়া — ফাঁক অক্ষরের মাঝে ([[fitSignature]]; মালিক, ২ ডিসেম্বর ২০২৬) --}}
                    <span class="sig-name text-start leading-tight" data-sig-name>
                        <b class="font-semibold tracking-wide" style="color: #007A99; font-size: 15px;">{{-- ⓘ UNIVER-চিহ্নের নীল, সাদায় পড়ার মতো গাঢ় (মালিক, ৩১ অক্টোবর ২০২৬) --}}{{ __('core.brand.powered_by_name') }}</b>
                        <em class="font-semibold text-(--color-brand-gold-deep)" style="font-size: 12.5px;">{{ __('core.brand.powered_by_slogan') }}</em>
                    </span>
                </div>

                <p class="mt-2">{{ __('core.brand.developed_by') }}</p>
                {{-- ⭐ সফটওয়্যার নিজের নামে সই করে — রঙিন ABOS লোগো + "Version x", তারিখের লাইনের সমান চওড়া; লোগো বাড়ে (মালিক, ২ ডিসেম্বর ২০২৬) --}}
                <p class="mt-1.5 tabular-nums text-sm font-semibold text-(--color-ink)" data-release-line>
                    <span class="sig-ver" data-sig-ver>
                        <img src="{{ asset('brand/abos-logo-lockup-transparent.png') }}" alt="ABOS" width="748" height="239" style="width: 70px">
                        <span>Version {{ \App\Core\Support\Release::padded() }}</span>
                    </span>
                </p>
                <p class="tabular-nums" data-release-dates>
                    @if (\App\Core\Support\Release::shownDate() !== '')
                        {{ __('core.brand.released') }} {{ \App\Core\Support\Release::shownDate() }}
                    @endif
                    @if (\App\Core\Support\Release::updatedDate())
                        · {{ __('core.brand.updated') }} {{ \App\Core\Support\Release::updatedDate() }}
                    @endif
                </p>
            </div>
        </footer>
        </div>
        @endif
    </div>
    {{-- ⭐ লোড হওয়ার পর্দা — পাতা বদলাতে দেরি হলে পুরো জীবন্ত লোগো (মালিক, ১ নভেম্বর ২০২৬: "loding eo Abos er full logo bosbe") --}}
    <div data-abos-loading class="abos-loading" aria-hidden="true"><x-brand.live-logo /></div>
</body>
</html>
