@props([
    'menu' => [],

    /**
     * সরু পর্দার জন্য — `lg`-এর নিচে দেখা যায়, উপরে নয়।
     *
     * ── কেন এই সুইচটা লাগল ───────────────────────────────────────────
     * `quiet` কঙ্কালে (Linear) উপরে কোনো বার থাকে না — সেটাই ওর পরিচয়।
     * কিন্তু সাইডবারটা `lg:flex`, অর্থাৎ ১০২৪px-এর নিচে সে-ও নেই, আর
     * নিচের bottom-nav `md:hidden`, অর্থাৎ ৭৬৮px-এর উপরে সে-ও নেই।
     *
     * ফলে বারটা তুলে নেওয়ার পর **৭৬৮ থেকে ১০২৩px-এ কোনো নেভিগেশনই
     * থাকত না** — মেনুর একশোটা লিংক DOM-এ থাকত, সবগুলো লুকানো
     * সাইডবারের ভেতরে। ধরা পড়েছে চারটা প্রস্থে মেপে, ১৪৪০px-এ দেখে নয়।
     *
     * Linear নিজেও সরু পর্দায় একটা হেডার দেখায়, তাই এটা নকলের সাথে
     * বিরোধ নয় — বরং নকলটা এখন সব প্রস্থেই সত্যি।
     */
    'narrow' => false,

    /**
     * ⭐ বারটা রেলের মাথার উপর দিয়ে যায় — পুরো চওড়া বার (`rail` রূপ; মালিক, ২১ অক্টোবর ২০২৬)।
     *
     * ⓘ তখন "≡" ঠিক রেলের কলামে বসে (একই `--spacing-sidebar-icon` প্রস্থ, মাঝখানে), আর তার ডানে ⊞ সব মডিউল।
     * ⛔ মালিকের ছবিতে "≡" অর্ধেক রেলের উপর, অর্ধেক বারের উপর — বারের নিজের ২০px বাঁ-ফাঁক তাকে রেলের মাঝ থেকে সরিয়ে দিত।
     */
    'overRail' => false,
])
@php
    // ⛔ ফাইলের মাথায় — আগে কেবল লোগোর ঘরে সংজ্ঞা ছিল, আর Tiles/Suite-এর মতো রূপে সেই ঘর আঁকা হয় না, তাই নিচের ☰ আর ৯ ফোঁটায়
    //    "Undefined variable" — পুরো পাতা ৫০০ (mgo-তে ধরা, ১৫ ডিসেম্বর ২০২৬)।
    $managioLook = config('abos.login_brand') === 'managio'
        ? \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui))
        : null;
@endphp

{{--
    টপ নেভিগেশন — সেকশন ১৫.১।

    কোম্পানি+শাখা │ Search │ ⛶ │ ভাষা │ ব্যবহারকারী+রোল

    কোম্পানির ব্লকটা বাঁয়ে, ডানে নয়।

    আগে ডানে ছিল, আর তাতে দুইটা সমস্যা হত। এক, পড়ার ক্রম উল্টো: বাঁ
    থেকে ডানে পড়া চোখ প্রথমেই "আমি কোন প্রতিষ্ঠানের হয়ে কাজ করছি" জানতে
    চায়, আর সেটা পাওয়া যেত সবার শেষে। দুই, ডান কোণে কোম্পানি ও
    ব্যবহারকারী পাশাপাশি বসত — দুইটা আলাদা প্রশ্নের উত্তর একই জায়গায়
    জট পাকিয়ে থাকত।

    এখন বাঁয়ে "কোথায় কাজ করছি", ডানে "আমি কে"।
--}}
@php
    $user = auth()->user();
    $company = $user?->currentCompany;
    $branch = $user?->currentBranch;

    /*
     * ⭐ বাঁ কোণের চিহ্ন — চলতি কোম্পানির নিজের লোগো, ABOS-এর নয় (মালিক, ২১ অক্টোবর ২০২৬)।
     *
     * ⓘ অনুরোধপ্রতি পড়া হয়, তাই কোম্পানি বদলালে পরের পাতাতেই নতুন লোগো। লোগো না থাকলে নামের দুই শব্দের প্রথম অক্ষর
     * ("আল-আমিন কর্পোরেশন" → "আক") কোম্পানির নিজের রঙের গোল ব্যাজে — রংটা id ধরে ছয়টার একটা, তাই একই কোম্পানি
     * সবসময় একই রঙে। ⓘ অক্ষর মানে একটা গোটা গ্রাফিম (`\X`), বাইট নয়; হসন্তে শেষ হলে পরেরটাও, নইলে "ক্" একা ঝুলত।
     * ⓘ ABOS-এর চিহ্ন রেলের মাথায়, হোমের বোতাম হয়ে ([[shell.sidebar]])।
     */
    $brandName = $company?->name() ?? 'UBOS';
    $brandLogo = $company?->logoUrl();
    $brandInitials = '';
    foreach (array_slice(preg_split('/\s+/u', trim($brandName), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2) as $word) {
        preg_match_all('/\X/u', $word, $graphemes);
        $letter = $graphemes[0][0] ?? '';
        if (str_ends_with($letter, "\u{09CD}") && isset($graphemes[0][1])) {
            $letter .= $graphemes[0][1];
        }
        $brandInitials .= mb_strtoupper($letter);
    }
    $brandTone = $company ? ((int) $company->id - 1) % 6 + 1 : 1;
@endphp

{{-- `data-topbar` — পাহারার জন্য, নকশার জন্য নয়।

     [[AClonePromisedAShapeAndDrewAnotherTest]] প্রতিটা রূপে মিলিয়ে দেখে
     ঘোষিত কঙ্কালটাই আঁকা হচ্ছে কি না। বারটা আছে কি নেই সেটা জানতে
     পর্দায় ধরার মতো একটা চিহ্ন লাগে, আর ক্লাস দিয়ে সেটা করা যায় না:
     ক্লাস নকশার সাথে বদলায়, আর তখন পাহারাটাও নিঃশব্দে অন্ধ হয়ে যেত।

     মানটাও দরকার — `full` না `narrow` — কারণ `quiet` রূপে বারটা
     থাকে, কিন্তু কেবল সরু পর্দায়। শুধু "আছে কি নেই" দেখলে পাহারাটা
     ওই দুইটার তফাত করতে পারত না। --}}
<header data-topbar="{{ $narrow ? 'narrow' : 'full' }}"
        @class([
            'topbar sticky top-0 z-30 flex h-(--spacing-header) shrink-0 items-center gap-2',
            'border-b border-(--color-topbar-border) bg-(--color-topbar) px-3 md:px-5',
            'md:ps-0' => $overRail,
            'lg:hidden' => $narrow,
        ])>

    {{-- রূপের নিজের অংশ — Odoo-র লঞ্চার, D365-এর ওয়াফল, ইত্যাদি।
         যে রূপের কিছু নেই তার জন্য এটা কিছুই আঁকে না। --}}
    <x-shell.chrome region="topbar-start" :menu="$menu ?? []" />

    {{--
        ⭐ SAP Fiori shell bar — ওয়েবের মান ধাপ ২ (মালিকের আদেশ "100% int. standard", ২০ অক্টোবর ২০২৬; নকশা:
        E:\ABOS\মালিকের-ফাইল\ওয়েবের-চেহারা-ভুল-ও-পরিকল্পনা-২০-অক্টোবর.pdf, পাতা ৩)।

        বাঁ থেকে ডানে, আর কিছু নয়:  [≡] ⊞ লোগো · কোম্পানি · শাখা ▾ │ একটাই খোঁজা │ ＋ তৈরি · 🔔 · ছবি

        ⛔ আগে বারে দশটার বেশি জিনিস ছিল (⊞ লঞ্চার, তৈরি, সবুজ টিক, কাগজ, 🔔, পূর্ণপর্দা, EN, 🌙, কোম্পানি, ⇄, ছবি) — Fiori-র
        বারে থাকে কেবল পরিচয়, খোঁজা আর কয়েকটা কাজ। ⓘ কিছুই হারায়নি, জায়গা বদলেছে, অ্যাপের বারের এক নিয়মে:
          · আমার সইয়ের অপেক্ষা বারেই থাকে, ＋ তৈরি আর 🔔-এর মাঝে, কেবল সইদাতার (মালিক, ২০ অক্টোবর); "সই হয়েছে, পোস্ট হয়নি" → ঘণ্টার প্যানেলের মাথায় "আপনার কাজ";
          · ভাষা, রং (ফোনের মতো · আলো · অন্ধকার), পূর্ণপর্দা, কোম্পানি বদল → ছবির মেনুতে;
          · মডিউলের লঞ্চার → ⊞ আবার বারে, "≡"-এর ডানে (মালিক, ২১ অক্টোবর ২০২৬: Odoo-র হোমের মতো পুরো পর্দা); রেলেও সব মডিউল;
          · চলতি মডিউলের নাম → মডিউল-প্যানেলের মাথায় আর পাতার পথে।
        ⓘ কোম্পানির সাথে শাখা সবসময় ([[shell.company-switcher]], মালিকের স্থায়ী নিয়ম)।
    --}}
    {{-- মেনু গুটানো-খোলার একমাত্র সুইচ — দুই অবস্থাতেই একই জায়গায় ($store.sidebar; [[AListenerNobodyEverBoundTest]]) --}}
    @php
        // ⭐ UBOS রূপে (navy) — মালিক, ১৮ ডিসেম্বর ২০২৬: কোম্পানির লোগো একদম বাঁ কিনারায় (রেলের কলামে), তারপর নাম; "≡" বার থেকে
        //   রেলের নিচে ছোট বোতামে ([[shell.sidebar]]), রেলের মাথার হোম-টাইল নেই — লোগোই হোম। অন্য রূপ আগের মতো।
        // ⭐ Managio-র সব রূপে একই শেল (মালিক, ২০ ডিসেম্বর ২০২৬, CO মারফত): "≡<" নেই, লোগো বর্গাকার একদম বাঁয়ে, ৯ ফোঁটা প্রোফাইলের পাশে
        // ⛔ কেবল যে রূপে রেল আঁকা হয় — "≡<"-এর বদলি তীর রেলের মাথায় থাকে; রেল-ছাড়া রূপে (rose) "≡<" না থাকলে মেনু গুটানোর
        //   কোনো বোতামই থাকত না (Mac imp2, ২০ ডিসেম্বর ২০২৬: managio/rose-এ তীর নেই)
        $shellLook = \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui));
        // ⭐ Univer (blue) রূপে সব সংস্করণে Managio-র হুবহু শেল — ABOS আর আদিতেও (মালিক, ২০ ডিসেম্বর ২০২৬, CO মারফত): বারে ABOS-এর
        //   চিহ্ন নেই, কোম্পানির লোগো বর্গাকার একদম বাঁয়ে, "≡<" রেলের মাথায়, ৯ ফোঁটা প্রোফাইলের পাশে; ABOS-এর চিহ্ন কেবল ফুটারে
        $univerShell = $shellLook === 'blue';
        $ubosLook = $overRail && ($shellLook === 'navy' || (($managioLook !== null || $univerShell) && \App\Core\Support\Ui::moduleRail($shellLook) !== 'none'));
    @endphp
    @if ($overRail)
        {{--
            ⭐ "≡" রেলের কলামেই — মালিক, ২১ অক্টোবর ২০২৬ (ছবিতে বোতামটা অর্ধেক রেলে, অর্ধেক বারে)।

            ঘরটা রেলের সমান: একই `w-(--spacing-sidebar-icon)`, একই `border-e` (স্বচ্ছ — দেখা যায় না, কেবল মাপ মেলায়), আর
            ভেতরে মাঝখানে; রেলের টাইলগুলোও ঠিক তাই ([[shell.sidebar]]-এর `nav`)। ⓘ ফলে "≡"-এর মাঝ আর রেলের আইকনের মাঝ
            একই x-এ, যে রূপ রেলের প্রস্থ যা-ই বসাক। বোতাম ৪০×৪০ (টাচ), আইকন ২২px, ঘষা পড়লে গোল হালকা জমিন।
            ⓘ বারের রং পুরো চওড়ায়, রেলের রং বারের নিচ থেকে — কোণে দুই রং কাটাকাটি করে না।
            ⓘ ফোনে রেল নেই (নিচের নেভিগেশন), তাই "≡"-ও নেই — কাজহীন বোতাম রাখা হয় না; ⊞ আর লোগো একই সারিতে থাকে।
        --}}
        {{-- ⓘ ফোনে ঘরটা `contents` (দেখা যায় না, ঘর নেয় না) — `hidden` হলে ভেতরের ⊞-এর পাতাও লুকাত, আর নিচের "আরও" কিছুই খুলত না
             (ডেমোতে মাপা, ৭ ডিসেম্বর ২০২৬: তিন রূপেই open=true কিন্তু পাতা display:none) --}}
        <div data-menu-cell
             class="w-(--spacing-sidebar-icon) shrink-0 items-center justify-center border-e border-transparent max-md:contents md:flex">
            {{-- ⭐ রঙিন ⊞ রেলের কলামে, তারপর ABOS-এর লেখা আর ☰ (মালিক, ১ নভেম্বর ২০২৬: NEXUS-এর ছবি — "Top barta ei rokom desine koro") --}}
            <x-shell.launcher :menu="$menu ?? []" />
        </div>
        {{-- ⓘ ১ নভেম্বরের নিয়ম (মেনু গুটালে লোগোও লুকায়) ১৬ ডিসেম্বর ২০২৬ মালিক বাতিল করেছেন — লোগো সবসময় থাকে --}}
        {{-- ⭐ আইকনসহ জীবন্ত লোগো, ১০টা নড়াচড়া পালা করে (মালিক, ৬ নভেম্বর ২০২৬: "logo icon soho live jibonto 10 ti movement") —
             সাদা পাতে, কারণ চিহ্নটা সাদা জমিনের জন্য আঁকা ([[x-brand.live-logo]]) --}}
        @php
            // ⓘ Managio-র নাম রূপ ধরে (মালিক, ১৪ ডিসেম্বর ২০২৬): ABOS সাধারণ (navy) — নীল বারে সাদা নাম; ABOS স্মার্ট (rose) —
            // সাদা পাত ছাড়া আসল গাঢ় নাম; Liquid Glass, Material ও বাকি রূপ — আসল রঙিন লোগো (চার বিন্দু + নাম) পাতে, আগের মতো।
            $managioLook = config('abos.login_brand') === 'managio'
                ? \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui))
                : null;
            // ⭐ সব রূপে, দুই ব্র্যান্ডে: ☰ চাপলে গুটায় শুধু নিচের মেনু — উপরের লোগো/নাম থাকে (মালিক, ১৬ ডিসেম্বর ২০২৬; ১ নভেম্বরের "লোগোও লুকাবে" বাতিল)
        @endphp
        @if ($managioLook !== null)
        {{-- ⭐ Managio: সাদা পাত নেই, বিন্দুও নেই (সেগুলো ⊞-এর জায়গায়) — নীল বারে কেবল সাদা "MANAGIO", ☰ সহ নিচের মেনুর
             চওড়াতেই শেষ হয় (মালিক, ১৪ ডিসেম্বর ২০২৬: "সাদা অংশটা ফালায় দেও, শুধু ম্যানেজিও নামটা লেখো … অতটুক পরিমাণেই") --}}
        <a href="{{ route('dashboard') }}" data-shell-product data-managio-wordmark
           class="hidden h-[46px] shrink-0 items-center px-3 md:flex w-[calc(var(--spacing-sidebar)-48px)] xl:w-[calc(var(--spacing-sidebar-wide)-48px)]"
           style="--topbar-control-h: 46px" title="Managio" aria-label="Managio">
            <img src="{{ asset($managioLook === 'rose' ? 'brand/managio/managio-wordmark-teal.png' : 'brand/managio/managio-wordmark-dark.png') }}?v=look-15dec-e" alt="" class="block h-auto max-h-[34px] w-full object-contain object-left">
        </a>
        @elseif ($univerShell)
        {{-- ⭐ ABOS/আদি · Univer: বারে পণ্যের চিহ্ন নেই — Managio-র মতোই লুকানো ঘর, যাতে রূপের সাজানোর নিয়ম
             (`:has([data-managio-wordmark])`, app.css) এখানেও খাটে: লোগো বর্গাকার একদম বাঁয়ে, নাম, শাখা (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
        <a href="{{ route('dashboard') }}" data-shell-product data-managio-wordmark data-brand-shell hidden tabindex="-1" aria-hidden="true"></a>
        @else
        <a href="{{ route('dashboard') }}" data-shell-product x-data
           class="hidden h-[46px] shrink-0 items-center overflow-hidden rounded-[12px] bg-(--color-logo-plate) px-4 md:flex" title="UBOS"
           style="--topbar-control-h: 46px"
           data-logo-plate>
            {{-- ⭐ চিহ্ন পুরোটা সাদা পাতের ভিতরে — মালিক, ৯ নভেম্বর ২০২৬ ("iconti tik koro box er bahire ache"): নড়াচড়ায় "A" ১.২৮ গুণ বড় আর
                 উপরে ওঠে। ⛔ আসল কারণ: বারের সাধারণ নিয়ম (`.topbar a` — ৩৬px) পাতটাকে ৩৬px করে রাখত, তাই ৪৬px চিহ্ন উপরে-নিচে বেরোত;
                 পাত ৪৬px — ৫৬px বারের ভিতরে, উপরে-নিচে ৫px ফাঁক (মালিক, পরে একই দিনে: বারের কিনারায় লেগে ছিল) — চিহ্ন ৩৬px (১.২৮ গুণে ~৪৬px), পাত নিজের বাইরে কিছু আঁকে না --}}
            <x-brand.live-logo class="h-[36px] w-auto" />
        </a>
        @endif
        @unless ($ubosLook)
        <button type="button"
                x-data
                data-menu-toggle
                data-sidebar-toggle
                @click="$store.sidebar.toggle()"
                class="hidden size-[40px] shrink-0 items-center justify-center rounded-full text-(--color-topbar-ink-muted)
                       transition-colors hover:bg-(--color-topbar-hover) hover:text-(--color-topbar-ink)
                       focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500) md:flex"
                style="--topbar-control-h: 40px"
                aria-label="{{ __('core.a11y.menu') }}"
                title="{{ __('core.a11y.menu') }}"
                :aria-expanded="$store.sidebar.collapsed ? 'false' : 'true'">
            {{-- ⭐ ১৬ ডিসেম্বর ২০২৬ (মালিক): ABOS-এর রূপেও একই তীর — খোলা থাকলে ‹ (লুকাও), বন্ধ থাকলে › (খোলো) --}}
                {{-- ⓘ Managio-র সব রূপে: Material-এর মতো তিন দাগ আর তীর — খোলা থাকলে ‹ (লুকাও), বন্ধ থাকলে › (খোলো)
                     (মালিক, ১৪ ডিসেম্বর ২০২৬: "হাইড করা আর ওপেন করার আইকন, এইটা বসাও সব দিকে") --}}
                <svg data-menu-toggle-arrow viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 6h12M3 12h9M3 18h12"/>
                    <path x-show="! $store.sidebar.collapsed" d="M21 9l-3 3 3 3"/>
                    <path x-show="$store.sidebar.collapsed" d="M18 9l3 3-3 3"/>
                </svg>
        </button>
        @endunless
    @else
        <button type="button"
                x-data
                data-sidebar-toggle
                    @click="$store.sidebar.toggle()"
                class="hidden size-9 shrink-0 items-center justify-center rounded-(--radius-field)
                       border border-(--color-topbar-border) text-(--color-topbar-ink-muted) transition-colors
                       hover:bg-(--color-topbar-hover) hover:text-(--color-topbar-ink) md:flex"
                aria-label="{{ __('core.a11y.collapse_sidebar') }}"
                :aria-expanded="$store.sidebar.collapsed ? 'false' : 'true'"
                :aria-label="$store.sidebar.collapsed
                    ? '{{ __('core.a11y.expand_sidebar') }}'
                    : '{{ __('core.a11y.collapse_sidebar') }}'">
            <x-ui.icon name="list" :size="18" />
        </button>
    @endif

    {{-- ⭐ ফোনের ☰ — বাঁ থেকে মেনু বের করে: মডিউলের রঙিন আইকন আর চলতি মডিউলের পুরো মেনু (মালিক, ৩০ অক্টোবর ২০২৬;
         Material 3 navigation drawer)। ⓘ কেবল ৭৬৮-এর নিচে; বড় পর্দার "≡" নিজের ঘরে, তাই এটা তার পরে — বারের প্রথম জিনিস "≡"-এর ঘরই থাকে। বোতাম ৪০×৪০ (আঙুলের মাপ)। --}}
    <button type="button"
            x-data
            data-phone-menu-toggle
            @click="$store.sidebar.phone = true"
            class="-ms-1 flex size-[40px] shrink-0 items-center justify-center rounded-full text-(--color-topbar-ink-muted)
                   transition-colors hover:bg-(--color-topbar-hover) hover:text-(--color-topbar-ink)
                   focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500) md:hidden"
            aria-label="{{ __('core.a11y.menu') }}"
            title="{{ __('core.a11y.menu') }}"
            :aria-expanded="$store.sidebar.phone ? 'true' : 'false'">
        <x-ui.icon name="list" :size="22" />
    </button>

    {{-- ⭐ ⊞ · লোগো · কোম্পানি · শাখা ▾ — এক সারিতে, ৩৭৫ থেকে ১৯২০px (মালিক, ২১ অক্টোবর ২০২৬)।
         ⓘ "≡"-এর কিনারা থেকে ঠিক ১৪px: ঘরের ভেতরে "≡"-এর ডানে (রেল − ৪০px) ÷ ২ ফাঁকা, তার পরে বারের `gap-2` — দুইটা বাদ দিয়ে বাকিটা। --}}
    <div data-shell-start class="flex min-w-0 shrink items-center gap-[10px] max-sm:gap-0">
        {{-- ⭐ ⊞ সব মডিউল — Odoo-র হোমের মতো পুরো পর্দা (মালিক, ২১ অক্টোবর ২০২৬; Google · M365 · Fiori সবারই আছে)।
             ⓘ টাইল রেলের একই তালিকা থেকে ($menu: অনুমতি আর মডিউলের সুইচ দুইটাই দেখা), তাই রেলে যা নেই লঞ্চারেও নেই। --}}

        {{-- ⭐ গ্রাহকের ব্র্যান্ড — চলতি কোম্পানির লোগো, চাপলে হোম; লোগো না থাকলে আদ্যক্ষরের ব্যাজ (উপরের `@php`)।
             মাপ: উচ্চতা ২৮px (৩২px পাতের ভেতরে), চওড়া বড়জোর ১৪০px, `object-contain` — চওড়া লোগো ছোট হয়, ভাঙে না।
             ⓘ ফোনে (sm-এর নিচে) বড়জোর ৫৬px: ৩৭৫px-এ ডানের কাজগুলোর পরে লোগো আর খোঁজার আইকনের জন্য ~১০৭px থাকে; ৬:১ লোগো
             ১৪০px নিলে খোঁজার আইকনটা লোগোর উপর চেপে বসত (ছবিতে দেখা, ২১ অক্টোবর ২০২৬)।
             লোগোর পেছনে হালকা পাত (`--color-company-logo-plate`) — অন্ধকারে, আর আলোতেও, কারণ এই রূপের বার আলোতেও গাঢ়।
             ⛔ আগে এখানে ABOS-এর চিহ্ন, আর কোম্পানির লোগো সুইচারের ভেতরে — এখন লোগো একবারই, এখানে; সুইচারে কেবল নাম। --}}
        @include('components.shell.partials.company-mark', ['brandName' => $brandName, 'brandLogo' => $brandLogo, 'brandInitials' => $brandInitials, 'brandTone' => $brandTone, 'company' => $company, 'markHidden' => false, 'square' => $ubosLook ?? false])

        {{-- কোম্পানি · শাখা ▾ — লোগোর ঠিক পাশে, সব মাপে (ফোনে নাম ছোট হয়ে কাটে, বার নয়); লোগো বাঁয়ের চিহ্নেই, তাই এখানে নয় --}}
        @if ($company)
            <div class="min-w-0 shrink" data-shell-company>
                <x-shell.company-switcher :company="$company" :branch="$branch" beside-mark />
            </div>
        @endif
    </div>

    {{-- একটাই খোঁজা — মাঝে, চওড়া; পাতা, মেনু, গ্রাহক, পণ্য আর কাগজের নম্বর সবই এখানে ([[SearchController::pagesMatching()]])।
         "/" বা Ctrl+K চাপলেও খোলে ([[commandCenter]])। --}}
    {{-- ⭐ খোঁজার ঘর নিজেই লেখার ঘর, ফল তার ঠিক নিচে (Fiori shell bar search; লাইভ-হটফিক্স, ২১ অক্টোবর ২০২৬)।
         ⛔ আগে এটা একটা বোতাম ছিল যা পুরো পাতার উপর আলাদা প্যালেট খুলত — নিজের দ্বিতীয় "যেকোনো কিছু খুঁজুন" ঘরসহ, আর চওড়া
         পর্দায় সেটা বাঁয়ে রেল-সাইডবারের উপর বসত (মালিকের স্ক্রিনশট, ১৬৮৭px)। এখন একটাই ঘর; Ctrl+K আর "/" এই ঘরেই আনে।
         ⓘ যুক্তি shell.js-এর commandCenter-এ (CSP-Alpine অ্যাট্রিবিউটে পদ্ধতি পড়ে না)। ⓘ ফোনে কেবল আইকন — চাপলে পুরো-প্রস্থে নামে। --}}
    <div x-data="commandCenter({ url: '{{ route('search') }}' })"
         data-shell-search :data-expanded="expandedFlag"
         @open-command-center.window="show()"
         @keydown.window="hotkey($event)"
         @click.outside="close()"
         {{-- ⓘ ms-auto (mx-auto নয়): ডানের ফাঁকা নেই, তাই কোপাইলটের মগজ ঘরের ঠিক পাশে (মালিক, ১২ নভেম্বর ২০২৬) --}}
         class="relative ms-auto flex min-w-0 flex-1 justify-end sm:max-w-xl sm:justify-start">

        <button type="button" data-search-icon @click="show()"
                aria-label="{{ __('core.action.search_everything') }}"
                class="flex size-(--spacing-touch) shrink-0 items-center justify-center rounded-(--radius-field)
                       text-(--color-topbar-ink) hover:bg-(--color-topbar-hover) sm:hidden">
            <svg viewBox="0 0 24 24" class="size-(--spacing-icon) fill-current" aria-hidden="true">
                <path d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2Zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12Z"/>
            </svg>
        </button>

        <label data-search-field
               class="flex min-h-(--spacing-touch) w-full min-w-0 items-center gap-2 rounded-(--radius-field)
                      border border-(--color-topbar-border) bg-(--color-topbar-field) px-3
                      text-(--color-topbar-ink-muted) transition-colors focus-within:border-(--color-topbar-ink-muted)
                      hover:border-(--color-topbar-ink-muted)">
            <svg viewBox="0 0 24 24" class="size-(--spacing-icon) shrink-0 fill-current" aria-hidden="true">
                <path d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2Zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12Z"/>
            </svg>
            <input x-ref="box" x-model="q" type="search" autocomplete="off" enterkeyhint="search"
                   @focus="show()" @input="ask()"
                   @keydown.down.prevent="next()"
                   @keydown.up.prevent="prev()"
                   @keydown.enter.prevent="choose($event)"
                   @keydown.escape.stop="dismiss()"
                   role="combobox" aria-autocomplete="list" aria-haspopup="listbox"
                   aria-label="{{ __('core.action.search_everything') }}"
                   aria-controls="command-hits" aria-expanded="false" :aria-expanded="open ? 'true' : 'false'"
                   :aria-activedescendant="activeId"
                   aria-keyshortcuts="/ Control+K"
                   placeholder="{{ __('core.action.search_everything') }}"
                   class="min-w-0 flex-1 border-0 bg-transparent text-sm text-(--color-topbar-ink) outline-none
                          placeholder:text-(--color-topbar-ink-muted)">
            <span x-show="busy" x-cloak class="text-xs" aria-hidden="true">…</span>
            <kbd class="ms-auto hidden rounded border border-(--color-topbar-border) px-1.5 text-xs md:inline" aria-hidden="true">/</kbd>
        </label>

        {{-- ⓘ ফল — ঘরের ঠিক নিচে, বাঁ কিনারা মিলিয়ে, প্রস্থ ঘরের সমান (অন্তত ৪৮০px); ডানে ছাড়ালে place() ভেতরে আনে।
             `pops-onto-page` — বারের ৩৬px বোতাম-উচ্চতার নিয়ম এখানে নয়। ⓘ জ্যামিতি inline: ক্লাস নীরবে না এলে গড়ন ভাঙত। --}}
        <div x-ref="panel" x-show="open" x-cloak data-search-panel
             class="pops-onto-page"
             style="position:absolute;top:calc(100% + 4px);left:0;z-index:60;width:max(100%, 480px);max-width:calc(100 * var(--fit-vw, 1vw) - 16px);
                    border-radius:12px;overflow:hidden;border:1px solid var(--color-border);background:var(--color-surface-card);
                    box-shadow:0 20px 60px color-mix(in srgb, black 25%, transparent)">
            <div style="max-height:calc(60 * var(--fit-vh, 1vh));overflow-y:auto">
                <template x-if="hint">
                    <p style="padding:16px;font-size:13px;color:var(--color-ink-muted)">{{ __('core.search.type_to_find') }}</p>
                </template>
                <template x-if="nothingFound">
                    <p style="padding:16px;font-size:13px;color:var(--color-ink-muted)">{{ __('core.search.nothing_found') }}</p>
                </template>

                <div id="command-hits" role="listbox" aria-label="{{ __('core.action.search_everything') }}">
                    <div x-show="recentList.length > 0" role="group" aria-labelledby="command-recent-label">
                        <p id="command-recent-label"
                           style="margin:0;padding:8px 14px 4px;font-size:11px;font-weight:600;color:var(--color-ink-muted)">{{ __('core.search.recent') }}</p>
                        <template x-for="(hit, i) in recentList" :key="hit.url">
                            <a :href="hit.url" :id="hitId(i)" role="option" :aria-selected="isActive(i) ? 'true' : 'false'"
                               @mousemove="point(i)"
                               class="hover:bg-(--color-surface-muted) aria-selected:bg-(--color-surface-muted)"
                               style="display:flex;align-items:baseline;gap:10px;padding:10px 14px;border-bottom:1px solid var(--color-border);text-decoration:none">
                                <span style="flex:none;font-size:11px;color:var(--color-ink-muted)" x-text="hit.type"></span>
                                <span style="flex:none;font-size:12px;color:var(--color-ink-muted)" x-text="hit.no"></span>
                                <span style="flex:1;font-size:13px;color:var(--color-ink-body)" x-text="hit.label"></span>
                            </a>
                        </template>
                    </div>

                    <div x-show="actionList.length > 0" role="group" aria-labelledby="command-actions-label">
                        <p id="command-actions-label"
                           style="margin:0;padding:8px 14px 4px;font-size:11px;font-weight:600;color:var(--color-ink-muted)">{{ __('core.search.actions') }}</p>
                        <template x-for="(act, j) in actionList" :key="act.url">
                            <a :href="act.url" :id="actionId(j)" role="option" :aria-selected="isActionActive(j) ? 'true' : 'false'"
                               @mousemove="pointAction(j)"
                               class="hover:bg-(--color-surface-muted) aria-selected:bg-(--color-surface-muted)"
                               style="display:flex;align-items:baseline;gap:10px;padding:10px 14px;border-bottom:1px solid var(--color-border);text-decoration:none">
                                <span style="flex:none;font-size:11px;color:var(--color-ink-muted)" x-text="act.type"></span>
                                <span style="flex:1;font-size:13px;color:var(--color-ink-body)" x-text="act.label"></span>
                            </a>
                        </template>
                    </div>

                    <template x-for="(hit, i) in hitList" :key="hit.url">
                        <a :href="hit.url" :id="hitId(i)" role="option" :aria-selected="isActive(i) ? 'true' : 'false'"
                           @mousemove="point(i)"
                           class="hover:bg-(--color-surface-muted) aria-selected:bg-(--color-surface-muted)"
                           style="display:flex;align-items:baseline;gap:10px;padding:10px 14px;border-bottom:1px solid var(--color-border);text-decoration:none">
                            <span style="flex:none;font-size:11px;color:var(--color-ink-muted)" x-text="hit.type"></span>
                            <span style="flex:none;font-size:12px;color:var(--color-ink-muted)" x-text="hit.no"></span>
                            <span style="flex:1;font-size:13px;color:var(--color-ink-body)" x-text="hit.label"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- ডানে কেবল এগুলো: কাজ শুরু (＋ তৈরি), আমার সইয়ের অপেক্ষা (সইদাতা হলে), সই হয়েছে-পোস্ট হয়নি, কী ঘটেছে (🔔), আর আমি কে (ছবি) --}}
    {{-- ⭐ কোপাইলট — সার্চ বক্সের ঠিক ডানে; চাপলে কেবল দ্রুত জিজ্ঞাসা (মালিক, ১২ নভেম্বর ২০২৬; পুরো কোপাইলট মডিউল বারে) --}}
    <x-shell.copilot-button />
    <div class="flex shrink-0 items-center gap-1" data-shell-actions>
        <x-shell.create-menu />
        {{-- ⭐ অনুমোদন — ＋ তৈরি আর 🔔-এর মাঝে, কেবল সইদাতার বারে (মালিক, ২০ অক্টোবর ২০২৬) --}}
        <x-shell.approval-quick-access />
        {{-- ⭐ সই হয়েছে, পোস্ট হয়নি — অনুমোদনের ঠিক পাশে, সংখ্যার ব্যাজসহ (মালিকের নিজের আইকন, ১১ অক্টোবর; লাইভ-হটফিক্স ২১ অক্টোবর
             ২০২৬: ঘণ্টার ভেতরে লুকিয়ে ছিল, মালিক বারে খুঁজে পাননি)। শূন্যে ব্যাজ নেই, আইকন থাকে। ঘণ্টার প্যানেলেরটাও থাকে। --}}
        <x-shell.signed-unposted bar />
        {{-- ⭐ বার্তা — ঘণ্টার আগে, কেবল তিন ABOS রূপে আর `messaging.use` চাবিতে (ওয়েব নমুনা M1UddRxK v7; [[MessengerChrome]]) --}}
        @if (class_exists(\App\Modules\Messaging\Support\MessengerChrome::class) && \App\Modules\Messaging\Support\MessengerChrome::on())
            @include('messaging::partials.topbar-chat')
        @endif
        {{-- ⭐ মেইল — বার্তার পাশে, কেবল তিন ABOS রূপে, `mail.use` আর চালু মেইলবক্স থাকলে (মেইল মডিউল, নমুনা v4 "ok") --}}
        @if (\Illuminate\Support\Facades\Route::has('mail.index') && class_exists(\App\Modules\Mail\Services\MailAccess::class)
            && \App\Modules\Mail\Services\MailAccess::showsOnBar(auth()->user()))
            @include('mail::partials.topbar-mail')
        @endif
        <x-shell.notification-bell />
        {{-- ⭐ UBOS (navy) রূপেও — মালিক, ১৬ ডিসেম্বর ২০২৬: "৯টা ফুটার আইকন … নোটিফিকেশনের ঘণ্টার ডানে, প্রোফাইল ছবির বাঁয়ে" --}}
        {{-- ⭐ ABOS/আদির UBOS (navy) রূপেও ৯ ফোঁটা প্রোফাইলের পাশে (মালিক, ১৬ ডিসেম্বর ২০২৬); ⓘ এক লাইনের রূপে — ব্লক-রূপ হলে উপরের মন্তব্যের শব্দটা থেকে শেষ পর্যন্ত সব গিলে ফেলত (ডেমো ৫০০) --}}
        @php($abosNavy = config('abos.login_brand') !== 'managio' && \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)) === 'navy')
        @if ($managioLook !== null || $abosNavy || \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)) === 'blue')
            {{-- ⭐ Managio · Material ও Liquid Glass: ৯ ফোঁটার মডিউল বোতাম ডানে, প্রোফাইলের ঠিক আগে — Google-এর নিজের জায়গা
                 (মালিক, ১৪ ডিসেম্বর ২০২৬: "তোমার সাজেস্ট মতো জায়গায় দাও") --}}
            <button type="button" data-m3-module-launcher x-data
                    @click.stop="$dispatch('open-module-launcher')"
                    aria-haspopup="dialog" aria-controls="module-launcher" aria-keyshortcuts="Alt+M"
                    aria-label="{{ __('core.ui.all_modules') }}" title="{{ __('core.ui.all_modules') }} (Alt+M)"
                    class="grid size-10 shrink-0 place-items-center rounded-full text-(--color-topbar-ink-muted) hover:bg-(--color-topbar-hover)
                           focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)">
                @if ($managioLook === 'glass')
                    {{-- ⓘ Liquid Glass-এ Managio-র চার রঙিন বিন্দু — কাচে ধূসর ৯ বর্গ ঝাপসা (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
                    <img src="{{ asset('brand/managio/favicon.svg') }}?v=final-13dec" alt="" aria-hidden="true" class="block size-[24px]">
                @else
                <svg viewBox="0 0 18 18" width="20" height="20" fill="currentColor" aria-hidden="true">
                    @foreach ([1, 7.5, 14] as $y)
                        @foreach ([1, 7.5, 14] as $x)
                            <rect x="{{ $x }}" y="{{ $y }}" width="3" height="3" rx=".4"/>
                        @endforeach
                    @endforeach
                </svg>
                @endif
            </button>
        @endif
        <x-shell.profile-menu :user="$user" :company="$company" :branch="$branch" />
    </div>
</header>
