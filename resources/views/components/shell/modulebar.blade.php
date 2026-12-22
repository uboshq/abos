@props(['menu' => []])

{{--
    টপবারের নিচের বার — চলতি মডিউলের ভিতরের পর্দাগুলো, ট্যাব হিসেবে।

    ── কী বদলাল, ১৩ সেপ্টেম্বর ২০২৬ ────────────────────────────────────
    আগে এখানে breadcrumb ছিল — "ড্যাশবোর্ড / অর্থ / ড্যাশবোর্ড"। সেটা
    বলত **আমি কোথায়**, কিন্তু পরের প্রশ্নটার উত্তর দিত না: *"এই
    মডিউলে আর কী কী আছে?"*

    ⓘ মালিকের চাওয়া (ছবি দিয়ে): বারটা phpMyAdmin-এর উপরের সারির মতো
    হবে — চলতি মডিউলের মেনু/সাব-মডিউলগুলো পাশাপাশি, চলতিটা চিহ্নিত।

    ⭐ আর পথটা এতে হারায় না, বরং স্পষ্ট হয়: মডিউলের নাম বাঁয়ে বসে
    থাকে, আর চলতি পর্দাটা নিচে দাগ দিয়ে জ্বলে। breadcrumb-এ যা তিনটা
    শব্দে বলা হত, এখানে তা **দেখা** যায় — সাথে কোথায় যাওয়া যায় তাও।

    ── কেন সব রূপে নয় ─────────────────────────────────────────────────
    `salesforce` ও `suite` রূপ নিজেরাই এমন একটা ট্যাব সারি আঁকে
    (`chrome/*`-এর `page-head`)। ⚠️ ওখানে এটাও বসালে **দুইটা ট্যাব বার**
    হত, একটার নিচে আরেকটা। তাই লেআউট ঐ দুইটায় পুরনো breadcrumb-ই রাখে।
    ⓘ তালিকাটা অনুমান নয়, মেপে বের করা — `grep "region === 'page-head'"`।
--}}
@php
    /*
     * চলতি মডিউল — তিন ধাপে, আর ক্রমটা গুরুত্বপূর্ণ।
     *
     * ⓵ কোনো সারি `active`? তাহলে ওটার মডিউল।
     * ⓶ না হলে রুটের নাম মডিউলের কোড দিয়ে শুরু কি না — ⓘ এটা লাগে
     *    কারণ রেকর্ডের ভিতরের পাতাগুলোয় (`…/42/edit`) কোনো মেনু সারি
     *    হুবহু মেলে না, অথচ মানুষ তখনো ঐ মডিউলেই আছেন।
     * ⓷ তাও না হলে কিছু নয় — ⛔ প্রথম মডিউলটা ধরে নেওয়া হয় না, কারণ
     *    ড্যাশবোর্ডে দাঁড়িয়ে "ক্রয়" জ্বলে থাকা মিথ্যা কথা বলত।
     */
    $route = (string) (request()->route()?->getName() ?? '');

    $current = collect($menu)->first(
        fn ($m) => collect($m['groups'])->flatten(1)->contains('active', true),
    ) ?? collect($menu)->first(
        fn ($m) => collect($m['codes'] ?? [])->contains(fn ($c) => str_starts_with($route, $c.'.')),
    );

    /*
     * ⚠️ `url` নেই এমন সারি ট্যাব হতে পারে না।
     *
     * এখনো-তৈরি-হয়নি সারিগুলো (`planned`) মেনুতে "শীঘ্রই" লেখা নিয়ে
     * দেখা যায়, কিন্তু ট্যাব-বারে ওদের জায়গা নেই: `href=""` মানে পাতাটা
     * নিজেকেই আবার খোলে, আর ব্যবহারকারী ভাবেন কিছুই হলো না।
     */
    /*
     * ⭐ গ্রুপের নামটা প্রতিটা সারির সাথে রাখা হয় — `flatten()` ওটা
     * ফেলে দিত।
     *
     * ⓘ কারণ আইকন ও রং আসে **গ্রুপ থেকে**: ১৬২টা মেনু সারির একটাও
     * নিজের আইকন ঘোষণা করে না, কিন্তু প্রতিটা সারি কোনো না কোনো গ্রুপে
     * আছে। তাই গ্রুপটা ধরে রাখলে সোজা-ট্যাবের মডিউলগুলোও আইকন পায়,
     * কোনো অনুমান ছাড়াই।
     */
    $tabs = $current
        ? collect($current['groups'])
            ->flatMap(fn ($items, $group) => collect($items)
                ->filter(fn ($row) => ($row['url'] ?? null) !== null)
                ->map(fn ($row) => $row + ['group' => $group]))
            ->values()
        : collect();

    $moduleUrl = $tabs->first()['url'] ?? null;

    /*
     * ── কখন গ্রুপে ভাগ, আর কখন সোজা সারি — মালিকের সিদ্ধান্ত ─────────
     *
     * ⚠️ হিসাব মডিউলে **২৯টা** পর্দা। সোজা সারিতে ওগুলো পর্দার বাইরে
     * চলে যায়, আর যে ট্যাব দেখাই যায় না সেটা ট্যাব নয়।
     *
     * ⭐ কিন্তু গ্রুপ করলে দাম আছে: পর্দায় পৌঁছাতে **একটা বাড়তি ক্লিক**।
     * ⓘ গ্রাহক বা এইচআর মডিউলে ছয়টা পর্দা — ওখানে ঐ ক্লিকটা কেবল বাধা,
     * কারণ ছয়টা এমনিতেই এক সারিতে ধরে।
     *
     * তাই সীমাটা: **আটের বেশি হলে গ্রুপ**। ⓘ সংখ্যাটা নিখুঁত নয়, কিন্তু
     * একটা সারিতে আটটার বেশি বাক্স চোখ আর "পড়ে" না, খুঁজতে হয়।
     *
     * আজকের ফল: Accounts (২৯) ও Finance (১১) গ্রুপ পায়; Approval (৮),
     * Backup (৭), Customer (৬), Hr (৬) সোজা সারিই থাকে।
     */
    $groupAfter = 8;

    $grouped = $current && $tabs->count() > $groupAfter;

    /*
     * গ্রুপগুলো — কেবল যেগুলোয় অন্তত একটা খোলা পর্দা আছে।
     *
     * ⓘ `planned` সারিগুলো বাদ পড়ায় কোনো গ্রুপ পুরো খালি হয়ে যেতে
     * পারে, আর খালি ড্রপডাউন খুলে মানুষ কিছুই পান না।
     */
    /*
     * ── গ্রুপের আইকন — অনুমান নয়, নামের মিল ───────────────────────────
     * ⭐ আইকনের তালিকায় `dashboard`, `transactions`, `reports`,
     * `settings` আগে থেকেই আছে, আর ওগুলো গ্রুপের চাবির হুবহু নাম। তাই
     * বেশিরভাগ গ্রুপ কোনো সিদ্ধান্ত ছাড়াই নিজের আইকন পায়।
     *
     * ⓘ কেবল `master`-এর কোনো আইকন নেই, তাই ওটার জন্য `book` — মাস্টার
     * তালিকাগুলো আসলে ব্যবসার খাতা।
     *
     * ⚠️ পর্দা-প্রতি আইকন এখনো নেই: ১৬২টা মেনু সারির একটাও নিজের আইকন
     * ঘোষণা করে না। তাই সোজা-ট্যাবের মডিউলগুলো (গ্রাহক, এইচআর) আইকন
     * ছাড়াই থাকে — ওটা স্টাইলের নয়, ডেটার কাজ।
     *
     * ⓘ অচেনা নাম দিলে `x-ui.icon` চুপ করে কিছুই আঁকে না, ভাঙে না।
     */
    // ⓘ এক করা মডিউলে অতিথির দলের চাবি "অতিথি:দল" — আইকন দলের নামে (২০ নভেম্বর ২০২৬)
    $groupIcon = fn (string $name): string => ['master' => 'book'][\Illuminate\Support\Str::afterLast($name, ':')] ?? \Illuminate\Support\Str::afterLast($name, ':');

    /*
     * ── আইকনের রং — গ্রুপ ধরে, আর স্থির ────────────────────────────────
     * মালিকের কথা: *"আইকনগুলো এত সাদামাটা কেন — এটার মতো রঙিন করো।"*
     *
     * ⓘ `x-ui.icon` আঁকে `currentColor` দিয়ে, তাই ওরা লেখার রংই নিত —
     * একরঙা, ফ্যাকাশে। রঙিন করতে হলে প্রতিটাকে আলাদা রং দিতে হয়।
     *
     * ⚠️ এখানে রংগুলো **স্থির** (টোকেন নয়), আর সেটা ইচ্ছাকৃত: এগুলো
     * থিমের রং নয়, **শ্রেণীর** রং — ঠিক যেমন ফোল্ডারের আইকন সব
     * থিমেই হলুদ থাকে। ⓘ থিমের সাথে বদলালে "সবুজ মানে লেনদেন" এই
     * শেখাটাই নষ্ট হত।
     *
     * ⓘ ৬০০ স্তর বেছে নেওয়া হয়েছে যাতে হালকা ও গাঢ় দুই থিমেই পড়া যায়।
     */
    $groupTint = fn (string $name): string => [
        'dashboard' => 'text-blue-600',
        'master' => 'text-violet-600',
        'transactions' => 'text-emerald-600',
        'reports' => 'text-amber-600',
        'settings' => 'text-slate-500',
    ][$name] ?? 'text-slate-500';

    /*
     * ── কোন গ্রুপ কখনো ভাঁজ হয় না — মালিকের সিদ্ধান্ত ─────────────────
     * মালিকের কথা: *"Transactions গুলো গ্রুপ থেকে বের করে দাও, পর্যাপ্ত
     * জায়গা আছে।"*
     *
     * ⭐ আর যুক্তিটা কাজের ছন্দেই: লেনদেন হলো **রোজকার কাজ** — আদায়,
     * পরিশোধ, জাবেদা, কন্ট্রা। ⓘ ওগুলোর জন্য প্রতিবার একটা গ্রুপ খুলতে
     * হলে দিনে বহুবার বাড়তি ক্লিক পড়ত। প্রতিবেদন বা সেটিংসে দিনে
     * একবারও যাওয়া হয় না, তাই ওগুলো ভাঁজেই থাক।
     *
     * ⓘ অর্থাৎ নিয়মটা "কয়টা সারি" নয়, **"কত ঘন ঘন লাগে"**।
     */
    $neverGrouped = ['transactions'];

    /*
     * ⛔ দেখানোর কিছু না থাকলে বারটাই নেই — DOM-এ নয়, কেবল লুকানো নয় (লাইভ-হটফিক্স, ২১ অক্টোবর ২০২৬; মালিকের ড্যাশবোর্ডের ছবি)।
     * ⓘ হোমে কোনো মডিউল নেই, ট্যাবও নেই; আর পর্দা নিজের বোতাম না পাঠালে (`crumb_actions`) বারটা উপরের বারের নিচে একটা খালি
     * ধূসর পট্টি হয়ে বসত — ফোনে সবসময়, বড় পর্দায় মেনু গুটালে। ⓘ পাতার শরীর লেআউটের আগে আঁকা হয়, তাই স্ট্যাকটা এখানে ভরা।
     */
    /*
     * ⭐ রঙিন বার — মালিক, ৯ নভেম্বর ২০২৬ (নমুনা "মেনু লুকালে উপরে দলের বার": "ok — eta korai ache sudu color kora baki")।
     * ⓘ প্রতিটা সারির দল, রং আর নিজের চিহ্ন বাঁয়ের রঙিন মেনুর একই তালিকা থেকে ([[MenuLook]]); ঘরের রং ঘরের প্রথম সারির দলে,
     * পাশাপাশি দুই দল অন্তত ৬০° দূরে ([[MenuLook::forBar()]])। তালিকায় নেই এমন সারি আগের মতো ধূসর।
     */
    $lookRows = $current ? collect($current['groups'])->flatten(1)->values()->all() : [];
    $lookOf = [];
    foreach (\App\Core\Navigation\MenuLook::forRows((string) ($current['code'] ?? ''), $lookRows) as $i => $look) {
        $lookOf[(string) ($lookRows[$i]['key'] ?? '')] = $look;
    }
    $lookFor = fn (array $row): array => $lookOf[(string) ($row['key'] ?? '')] ?? ['kind' => null, 'icon' => null];
    $mc = fn (?string $colour): ?string => $colour === null ? null : ltrim($colour, '#');

    $hasCrumbs = trim($__env->yieldPushContent('crumb_actions')) !== '';
    $showBar = $tabs->isNotEmpty() || $hasCrumbs;

@endphp

{{--
    টপবারের ঠিক নিচে আটকে থাকে, তার সাথেই — `sticky top-(--spacing-header)`।

    ⓘ স্ক্রল করার সাথে সাথে উঠে গেলে লম্বা তালিকার মাঝখানে "আমি কোথায়,
    আর পাশে কী আছে" — দুইটা প্রশ্নেরই উত্তর হারাত, অথচ প্রশ্ন দুইটা ঠিক
    তখনই ওঠে।

    `z` টপবারের এক ধাপ নিচে, যাতে টপবারের ড্রপডাউনগুলো এর উপর দিয়ে খোলে।
--}}
{{--
    ── পটিটার চেহারা: মালিকের দেওয়া phpMyAdmin-এর বার ─────────────────
    মালিকের কথা: *"১০০% এরকম চাই — color, font, সব।"*

    ⓘ ঐ বারের গড়নটা তিনটা জিনিসে: (১) উপর থেকে নিচে হালকা ধূসর
    গ্রেডিয়েন্ট, (২) প্রতিটা ট্যাব একটা পাতলা বর্ডারের ঘর, পাশাপাশি
    লাগানো — আলাদা ভাসমান বোতাম নয়, (৩) ছোট হরফ, স্বাভাবিক ওজন।

    ⚠️ রংগুলো কাঁচা হেক্সে বসানো হয়নি, টোকেন দিয়ে। ⓘ কারণ এই
    ব্যবস্থায় গাঢ় থিম আছে, আর হেক্স বসালে গাঢ় থিমে ধূসরের উপর ধূসর
    লেখা পড়ত — পড়াই যেত না। টোকেন ব্যবহার করায় গড়নটা এক থাকে, আর
    থিম বদলালে রং তার সাথে যায়।
--}}
{{-- ⓘ `data-module-bar` — মাপার জন্য একটা স্থায়ী হাতল।

     ⚠️ এটা বসানো হয়েছে কারণ যাচাই করতে গিয়ে আমি তিনবার **ভুল এলিমেন্ট**
     মেপেছি: `aria-label` ধরে খুঁজছিলাম, আর একই লেখা নিচের মোবাইল-নেভেও
     আছে। ⓘ যে চিহ্ন দিয়ে খোঁজা হয় সেটা অনন্য না হলে মাপটাই মিথ্যা। --}}
{{-- ⭐ মালিক, ১ অক্টোবর ২০২৬: *"menubar open korle topbare menu dekhabena, menubar bondo thakle topbare menu dekhabe"*।
     ⓘ একই মেনু দুই জায়গায় নয়: বড় পর্দায় বাঁয়ের মেনু খোলা থাকলে এই সারি লুকানো, গুটালে ফেরে।
     ⓘ বড় পর্দার নিচে (ফোন, ট্যাবলেট) বাঁয়ের মেনু প্যানেলই থাকে না, তাই সারিটা সবসময়।
     ⚠️ স্থির ক্লাস খোলা অবস্থা ধরে (সাইডবারের ডিফল্টের মতো), Alpine কেবল গুটানোটা সামলায়। --}}
{{-- ⛔ `x-data` নিজেই — বারটা কোনো Alpine উপাদানের ভেতরে নয়, তাই এটা ছাড়া `:class` চলতই না,
     আর মেনু গুটালেও সারিটা ফিরত না (মালিক, ১ অক্টোবর: "top menubar ekdom bad dile keno")। --}}
@if ($showBar)
<div data-module-bar
     x-data
     {{-- ⓘ ফোনে (৭৬৮-এর নিচে) নেই: একই মেনু ☰-এর ড্রয়ারে ([[shell.sidebar]], মালিক ৩০ অক্টোবর ২০২৬) — এখানে গ্রুপের
          ড্রপডাউন বলে সারি মোড়ায়, আর ৩৯০-এ তিন সারি জুড়ে পাতার অর্ধেক মাথা খেত (মাপা, হিসাবের ড্যাশবোর্ড) --}}
     class="sticky top-(--spacing-header) z-20 flex min-h-(--spacing-field-compact) shrink-0 items-center gap-2
            py-1 ps-2 pe-3 md:pe-5 print-hide lg:hidden max-md:hidden!"
     :class="$store.sidebar.collapsed && 'lg:flex!'"
     style="background:var(--color-modulebar, var(--color-surface-muted));
            border-bottom:1px solid var(--color-modulebar-border, var(--color-border))">

    {{--
        ট্যাবগুলো — সোজা মোডে এক সারিতে আর বেশি হলে পাশে স্ক্রল;
        গ্রুপ-মোডে দরকারে দ্বিতীয় সারিতে নেমে যায়।

        ⚠️ সোজা মোডে মোড়ানো (`flex-wrap`) হয় না, আর কারণটা এখনো খাটে:
        একটা মডিউলে বিশটা পর্দা থাকতে পারে (Accounts-এ আছে), মোড়ালে
        বারটার উচ্চতা পর্দাভেদে বদলাত আর নিচের পুরো পাতাটা লাফাত। ⓘ ওখানে
        স্ক্রলই স্থিতিশীল উত্তর, আর ওখানে ড্রপডাউনও নেই বলে স্ক্রল করা
        যায়ও।
    --}}
    {{--
        ⚠️ `overflow-x-auto` **কেবল সোজা ট্যাবের বেলায়**, আর গ্রুপ-মোডে
        তার বদলে `flex-wrap`।

        ⛔ কেন গ্রুপ-মোডে স্ক্রল নয়: `overflow-x-auto` একটা ক্লিপিং বাক্স
        তৈরি করে, তাই ভিতরের `absolute` ড্রপডাউনগুলো কেটে যেত — খুলত,
        কিন্তু দেখা যেত না। প্রথম খসড়ায় ঠিক তাই হয়েছিল: গ্রুপে চাপলে
        কিছুই হচ্ছে না মনে হত।

        ── ⛔ আর এখানে আগে একটা ভুল অনুমান লেখা ছিল ──────────────────────
        লেখা ছিল *"গ্রুপ-মোডে স্ক্রলের দরকার নেই: ২৯টা পর্দা পাঁচটা ঘরে
        নেমে আসে, যা এমনিতেই এক সারিতে ধরে"*। ⚠️ ২৮–২৯ সেপ্টেম্বরে বিক্রয়ে
        নতুন ভাঁজ যোগ হওয়ার পর সেটা আর সত্য নয়।

        ⓘ মাপা হয়েছে ১৩৬৬×৯০০-এ: বারের **শেষ ঘরটা** পর্দার ডান ধার থেকে
        ৪৫৭px (`/dashboard/sales`) আর ৪৯৬px (`/sales/overview`) বাইরে ছিল,
        আর নথির পাশে-স্ক্রলও ছিল ঠিক ৪৫৭ আর ৪৯৬ — অর্থাৎ বারটাই **গোটা
        পাতা** নিয়ে পাশে সরিয়ে দিচ্ছিল। হিসাবের পাতাগুলো পরিষ্কার ছিল,
        কারণ ওখানে ঘর কম।

        ── ⚠️ মোড়ানোর দামটাও লেখা থাকা দরকার ───────────────────────────
        উপরের মন্তব্যে বলা আপত্তিটা সত্যি: মোড়ালে বারের উচ্চতা পর্দাভেদে
        বদলায়, আর নিচের পাতা এক সারির সমান লাফায়। ⭐ তবু এটাই বাছা হলো,
        কারণ গোটা পাতা আড়াআড়ি সরে যাওয়া তার চেয়ে অনেক খারাপ: তখন ডান
        দিকের বোতামগুলো পর্দার বাইরে চলে যায় আর মানুষ ওগুলো খুঁজেই পান না।

        ⓘ `fixed`/anchor positioning দিয়ে স্ক্রল **আর** ড্রপডাউন দুইটাই
        রাখা যেত, কিন্তু সেটা চালুর পরের কাজ — আজ সবচেয়ে কম ঝুঁকির পথটাই।
    --}}
    <nav @class([
             'flex min-w-0 flex-1 items-center',
             'overflow-x-auto' => ! $grouped,
             /* ⓘ `gap-y-1` — নাহলে দ্বিতীয় সারিটা প্রথমটার গায়ে লেগে
                থাকত আর দুইটা সারি একটা পুরু ফিতা মনে হত */
             'flex-wrap gap-y-1' => $grouped,
         ])
         aria-label="{{ __('core.a11y.breadcrumb') }}">

        @if (! $grouped)
            {{-- ⭐ সোজা ট্যাবও বাঁয়ের মেনুর ক্রমে ([[MenuLook::arrange()]]; `order` না থাকলে আগের মতো) — মালিক, ২ ডিসেম্বর ২০২৬ --}}
            @php $tabs = collect(\App\Core\Navigation\MenuLook::arrange((string) ($current['code'] ?? ''), $tabs->values()->all())); @endphp
            @php $tabColours = \App\Core\Navigation\MenuLook::forBar($tabs->map(fn ($t) => $lookFor($t)['kind'])->all()); @endphp
            {{-- ⓘ `active` মেনু থেকেই আসে — এখানে আবার `routeIs()` লিখলে
                 দুই জায়গায় দুই নিয়ম হত, আর রেকর্ডের ভিতরে ঢুকলে একটা
                 জ্বলত আর অন্যটা নিভত (TheTrailWentBlankInsideARecordTest)। --}}
            @foreach ($tabs as $tab)
                {{-- ⚠️ নিচের `-ms-px`, `first:rounded-s-*` ও `last:rounded-e-*`
                     **আর খাটে না** — ১৫ সেপ্টেম্বর ২০২৬-এ মালিক ঘরগুলো
                     ত্রিমাত্রিক করতে বলেছেন, আর `app.css`-এর
                     `.modulebar-cell` (যেটা `@layer`-এর বাইরে বলে
                     ইউটিলিটিকে হারায়) এখন নিজেই ফাঁক ও গোল কোণা বসায়।

                     ⓘ ক্লাসগুলো রেখে দেওয়া হয়েছে ইচ্ছাকৃতভাবে: CSS-টা
                     কোনোদিন সরলে ঘরগুলো আগের জোড়া-লাগা চেহারাতেই ফিরবে,
                     ভেঙে পড়বে না। ⛔ কিন্তু কেউ যেন পড়ে ভেবে না বসেন
                     ওগুলোই আজকের চেহারা ঠিক করছে — করছে না। --}}
                @php $tabMc = $mc($tabColours[$loop->index] ?? null); $tabIcon = $lookFor($tab)['icon']; @endphp
                <a href="{{ $tab['url'] }}"
                   @class([
                       'shrink-0 whitespace-nowrap -ms-px px-3 py-1 text-xs transition-colors first:ms-0 first:rounded-s-(--radius-field) last:rounded-e-(--radius-field)',
                       'modulebar-cell modulebar-cell-on' => $tab['active'] ?? false,
                       'modulebar-cell' => ! ($tab['active'] ?? false),
                   ])
                   @if ($tabMc) data-mc="{{ $tabMc }}" data-bar-kind="{{ $lookFor($tab)['kind'] }}" @endif
                   @if ($tab['active'] ?? false) aria-current="page" @endif>
                    <span class="flex items-center gap-1.5">
                        @if ($tabMc && $tabIcon)
                            <x-ui.licon :name="$tabIcon" :size="14" class="modulebar-licon" />
                        @else
                            <x-ui.icon :name="$tab['icon'] ?? $groupIcon($tab['group'])" :size="14"
                                       :class="$groupTint($tab['group'])" />
                        @endif
                        {{ $tab['label'] }}
                    </span>
                </a>
            @endforeach
        @else
            {{--
                ⭐ ক্রমটা `module.php`-র ঘোষণার ক্রমেই — মালিকের নির্দেশ
                (১৪ সেপ্টেম্বর): *"Dashboard প্রথমে থাকবে সব জায়গায়।"*

                ⛔ আগে আমি খোলা সারিগুলো (লেনদেন) আগে আর ভাঁজ করা গ্রুপগুলো
                পরে আঁকতাম, দুইটা আলাদা লুপে। ⓘ তাতে অর্থ মডিউলে
                "ড্যাশবোর্ড" **নয় নম্বরে** গিয়ে পড়ত, কারণ সে একটা গ্রুপ
                আর লেনদেনের সারিগুলো খোলা।

                ⓘ এখন একটাই লুপ, ঘোষণার ক্রম ধরে — আর প্রতিটা মডিউলের
                `module.php`-তে `dashboard` সবার উপরে লেখা, তাই ক্রমটা
                আলাদা করে বসাতে হয়নি; ঠিক জায়গা থেকে আসছে।
            --}}
            @php
                /*
                 * ── ⭐ বারের ঘরগুলো — আগে গোনা, তারপর আঁকা, ২৪ সেপ্টেম্বর ২০২৬ ──
                 *
                 * ⓘ আগে দলটা হয় পুরো খুলত, নয় পুরো ভাঁজ হত। ⛔ তাতে মালিকের
                 * চাওয়াটা বলাই যেত না: *"Control Panel setings er baire thakbe
                 * bare"* — অর্থাৎ **একটা দলের একটা সারি** বাইরে, বাকিরা ভিতরে।
                 *
                 * ⭐ তাই ঘরগুলো এখানে তালিকা হিসেবে তৈরি হয়, আর নিচে একটাই লুপ
                 * ওদের আঁকে। ⚠️ একটাই লুপ থাকা বাধ্যতামূলক: দুইটা লুপ হলে খোলা
                 * সারিগুলো আগে আর ভাঁজগুলো পরে পড়ত, আর "ড্যাশবোর্ড সব জায়গায়
                 * প্রথমে" (১৪ সেপ্টেম্বর) ভাঙত।
                 */
                $cells = collect();

                /*
                 * ⭐ এক লাইনের বার — মালিক, ৯ নভেম্বর ২০২৬ (মজুদ আর ডকুমেন্টের দুই লাইনের ছবি: "ek line newar ki bebosta?" → প্রস্তাব
                 * "বাঁয়ের মেনুর ভাগগুলোই উপরে ড্রপডাউন" → "ok … nomuna lagbe na direct kaj koro")। ঘর হয় বাঁয়ের মেনুর দল ধরে
                 * ([[MenuLook]]-এর `kind`, বাঁয়ের রঙিন মাথাগুলো): এক দলে একটাই পাতা হলে সোজা ঘর, বেশি হলে দলের নামে ড্রপডাউন।
                 * ⓘ এতে ১৫ সেপ্টেম্বরের "লেনদেন কখনো ভাঁজ নয়" ([[$neverGrouped]]) আর খাটে না — মালিকের এই নতুন চাওয়া পুরনোটার
                 * পরে, আর লেনদেন এখন নিজের দলের ড্রপডাউনে। ⚠️ কোনো সারি কোনো দলে না পড়লে (`menu-look.php`-এ নেই) পুরনো নিয়মই।
                 */
                $oneLine = 10;
                // ⓘ এক করা মডিউলের দলগুলো মালিকের ক্রমে ([[MenuLook::arrange()]], ২০ নভেম্বর ২০২৬) — ক্রম না দেওয়া মডিউলে আগের মতো
                $kindRows = collect(\App\Core\Navigation\MenuLook::arrange((string) ($current['code'] ?? ''), $tabs->values()->all()));
                /*
                 * ⓘ দল চেনা হয় ক্যাটালগ থেকে — বাঁয়ের মেনুতে মাথা-ছাড়া সারিও (মালিক, ২০ ডিসেম্বর ২০২৬: এক সারির দল মাথা ছাড়া; 'direct')
                 *   [[MenuLook::forRows()]]-এ kind null পায়, অথচ সে দল-হারা নয়। ⛔ আগে ওই null দেখে বার দলের নিয়মই ছেড়ে দিত — মজুদে ১৪,
                 *   ডকুমেন্টে ১৯ ঘর, আবার দুই লাইন (mnr1: ALongModuleBarFoldsByTheMenuGroupsTest)। মাথা-ছাড়া সারি বারেও নিজের ঘর।
                 */
                $catalogKinds = \App\Core\Navigation\MenuLook::data()['modules'][(string) ($current['code'] ?? '')] ?? [];
                $headless = $kindRows->map(fn ($r) => $lookFor($r)['kind'] === null && isset($catalogKinds[(string) ($r['key'] ?? '')]));
                $kindOfRow = $kindRows->map(fn ($r) => $lookFor($r)['kind'] ?? ($catalogKinds[(string) ($r['key'] ?? '')][0] ?? null));
                $byKind = $kindOfRow->every(fn ($k) => $k !== null);

                if ($byKind) {
                    // ⓘ একই দল একবারই, প্রথম যেখানে আসে সেখানে — দলের সারিগুলো মেনুতে পাশাপাশি না থাকলেও (হিসাবে "রিপোর্ট"
                    //   দুই জায়গায় ছিল, বারে দুইটা একই নামের ঘর হত)
                    //   ⭐ `loose` সারি (মালিক, ২৪ সেপ্টেম্বর: "Control Panel setings er baire thakbe bare") দলে ঢোকে না, নিজের ঘর
                    $runs = [];
                    foreach ($kindRows as $i => $row) {
                        $k = ($row['loose'] ?? false) === true || $headless[$i] ? 'loose:'.$i : $kindOfRow[$i];
                        $runs[$k] ??= ['kind' => $kindOfRow[$i], 'items' => []];
                        $runs[$k]['items'][] = $row;
                    }

                    $kindCells = collect();
                    foreach ($runs as $run) {
                        $items = collect($run['items']);
                        $kindCells[] = $items->count() === 1
                            ? ['tab' => $items->first(), 'group' => $items->first()['group']]
                            : ['fold' => $run['kind'], 'items' => $items, 'icon' => $groupIcon($items->first()['group']),
                                'group' => $items->first()['group'], 'label' => __('core.menu_kind.'.$run['kind'])];
                    }
                }

                /*
                 * ⭐ এক করা মডিউলের অতিথি (হিসাব ও অর্থে অর্থ, বিক্রয়ে গ্রাহক …; মালিক, ২০ নভেম্বর ২০২৬) — প্রত্যেকে বারের শেষে নিজের
                 * এক ড্রপডাউনে, নামটা তার দলের ([[MenuLook]]); আশ্রয়দাতার নিজের ঘরগুলো আগের মতোই, আর ঘর-না-দল বাছাইও কেবল তার ঘর গুনে।
                 */
                $guestCells = [];

                foreach ($current['groups'] as $name => $raw) {
                    $items = collect($raw)
                        ->filter(fn ($r) => ($r['url'] ?? null) !== null)
                        ->map(fn ($r) => $r + ['group' => $name])
                        ->values();

                    if ($items->isEmpty()) {
                        continue;
                    }

                    if (str_contains((string) $name, ':')) {
                        $guestCode = \Illuminate\Support\Str::before((string) $name, ':');
                        $guestCells[$guestCode] = ($guestCells[$guestCode] ?? collect())->concat($items);

                        continue;
                    }

                    $out = $items->filter(fn ($r) => ($r['loose'] ?? false) === true)->values();
                    $in = $items->reject(fn ($r) => ($r['loose'] ?? false) === true)->values();

                    /*
                     * ⓘ ভাঁজ না হওয়া দল (লেনদেন), আর ভাঁজে একটাই সারি বাকি —
                     * দুইটাই পুরোটা বাইরে। ⛔ এক সারির ড্রপডাউন মানে একটা ক্লিক
                     * নষ্ট: খুলে দেখা যায় ভিতরে যা ছিল বাইরেই লেখা।
                     */
                    if (in_array($name, $neverGrouped, true) || $in->count() === 1) {
                        $out = $items;
                        $in = collect();
                    }

                    /*
                     * ⭐ দলের ভিতরের ভাঁজ — ১৯ সেপ্টেম্বর ২০২৬, মালিক: ভাউচার
                     * তালিকা, আদায়, পরিশোধ, খরচ, জাবেদা, কন্ট্রা *"eigulo mile
                     * ekta group korlei hoy"*। একই `cluster` নামের সারিগুলো
                     * প্রথমটার জায়গায় এক ড্রপডাউনে বসে; বাকিরা সরাসরি ঘর।
                     */
                    $already = [];

                    foreach ($out as $tab) {
                        $cluster = $tab['cluster'] ?? null;
                        $members = $cluster === null ? collect() : $out->where('cluster', $cluster)->values();

                        if ($members->count() < 2) {
                            $cells[] = ['tab' => $tab, 'group' => $name];
                        } elseif (! isset($already[$cluster])) {
                            $already[$cluster] = true;
                            $cells[] = ['fold' => $cluster, 'items' => $members,
                                'icon' => $members->first()['icon'] ?? $groupIcon($name), 'group' => $name];
                        }
                    }

                    if ($in->isNotEmpty()) {
                        $cells[] = ['fold' => $name, 'items' => $in,
                            'icon' => $groupIcon($name), 'group' => $name];
                    }
                }

                /*
                 * ⓘ দলের ঘর কেবল যেখানে আগের ঘরগুলো এক লাইনে ধরত না (দশের বেশি ঘর — মজুদ, ডকুমেন্ট, বিক্রয়)। যে বার আগে থেকেই
                 * এক লাইনে, সেখানে মালিকের আগের সিদ্ধান্তগুলো অক্ষত: হিসাবের এক "ভাউচার" বোতাম (১৯ সেপ্টেম্বর), সিস্টেমের মাস্টার
                 * সারি বারে সরাসরি আর নোটিশের নিজের ভাঁজ।
                 */
                //   ⓘ আর কেবল তখনই, যখন দলের ঘরে সংখ্যাটা সত্যিই কমে — সিস্টেমে মালিকের "বারে সরাসরি" সারিগুলো দলে ঢোকে না, সেখানে
                //   বদলালে নোটিশের ভাঁজও ভাঙত আর ঘর বাড়ত (মাপা: ১৫টা, দুই লাইন)
                $hostCells = $cells->count();
                $hostKindCells = $byKind
                    ? $kindCells->filter(fn ($c) => ! str_contains((string) ($c['group'] ?? ''), ':'))->count()
                    : 0;

                foreach ($guestCells as $guestCode => $guestItems) {
                    $guestItems = $guestItems->values();
                    $cells[] = $guestItems->count() === 1
                        ? ['tab' => $guestItems->first(), 'group' => $guestItems->first()['group']]
                        : ['fold' => (string) $guestCode, 'items' => $guestItems,
                            'icon' => $groupIcon($guestItems->first()['group']), 'group' => $guestItems->first()['group'],
                            'label' => $current['guest_labels'][$guestCode] ?? (string) $guestCode];
                }

                if ($byKind && $hostCells > $oneLine && $hostKindCells < $hostCells) {
                    $cells = $kindCells;
                }

                // ⭐ বারের ঘর বাঁয়ের মেনুর ক্রমে, অতিথিসহ ([[MenuLook::barOrder()]]; মালিক, ২ ডিসেম্বর ২০২৬ — বিক্রয়ে "গ্রাহক" শেষে ছিল)
                //   ⓘ ঘরের জায়গা (demo-তে মাপা, ২ ডিসেম্বর ২০২৬), "শুরু" বাদে:
                //   • অতিথি (গ্রাহক, সরবরাহকারী, বাকি নিয়ন্ত্রণ …) — তার প্রথম সারির দলে, মানে ড্যাশবোর্ডের পরের মূল তালিকা; বেশির ভাগ
                //     ধরলে গ্রাহক তার রিপোর্টগুলোর টানে শেষে যেত
                //   • মডিউলের নিজের ভাঁজ — তার বেশির ভাগ সারির দলে (সমান হলে আগেরটা); হিসাবের "রিপোর্ট" ভাঁজের প্রথম সারি দিনের খাতা
                //     ("দৈনিক"), প্রথমটা ধরলে রিপোর্ট তৃতীয় ঘরে বসত
                $cells = $cells->values();
                $cells = collect(\App\Core\Navigation\MenuLook::barOrder(
                    (string) ($current['code'] ?? ''),
                    $cells->map(function ($c) use ($lookFor) {
                        $kinds = (isset($c['fold']) ? $c['items'] : collect([$c['tab']]))->map(fn ($r) => $lookFor($r)['kind'])->values();
                        $real = $kinds->filter(fn ($k) => $k !== null && $k !== 'start')->values();

                        if ($real->isEmpty()) {
                            return $kinds->first();
                        }

                        if (str_contains((string) ($c['group'] ?? ''), ':')) {
                            return $real->first();
                        }

                        $counts = array_count_values($real->all());

                        return array_search(max($counts), $counts, true);
                    })->all(),
                ))->map(fn (int $i) => $cells[$i]);
            @endphp

            @php
                $cellKinds = $cells->map(fn ($c) => $lookFor(isset($c['fold']) ? $c['items']->first() : $c['tab'])['kind'])->all();
                $cellColours = \App\Core\Navigation\MenuLook::forBar($cellKinds);
            @endphp
            @foreach ($cells as $cell)
                @php $cellMc = $mc($cellColours[$loop->index] ?? null); $cellKind = $cellKinds[$loop->index] ?? null; @endphp
                @if (isset($cell['fold']))
                    <x-shell.modulebar-menu :fold="$cell['fold']"
                                            :label="$cell['label'] ?? __('core.menu.'.$cell['fold'])"
                                            :icon="$cell['icon']"
                                            :tint="$groupTint($cell['group'])"
                                            :items="$cell['items']"
                                            :mc="$cellMc"
                                            :kind="$cellKind"
                                            :licon="$cellKind === null ? null : (\App\Core\Navigation\MenuLook::KIND_ICONS[$cellKind] ?? $lookFor($cell['items']->first())['icon'])"
                                            :item-icons="$cell['items']->mapWithKeys(fn ($r) => [(string) ($r['key'] ?? '') => $lookFor($r)['icon']])->all()" />
                    @continue
                @endif

                @php $tab = $cell['tab']; $tabIcon = $lookFor($tab)['icon']; @endphp
                <a href="{{ $tab['url'] }}"
                   @class([
                       'shrink-0 whitespace-nowrap -ms-px px-3 py-1 text-xs transition-colors first:ms-0 first:rounded-s-(--radius-field)',
                       'modulebar-cell modulebar-cell-on' => $tab['active'] ?? false,
                       'modulebar-cell' => ! ($tab['active'] ?? false),
                   ])
                   @if ($cellMc) data-mc="{{ $cellMc }}" data-bar-kind="{{ $cellKind }}" @endif
                   @if ($tab['active'] ?? false) aria-current="page" @endif>
                    <span class="flex items-center gap-1.5">
                        @if ($cellMc && $tabIcon)
                            <x-ui.licon :name="$tabIcon" :size="14" class="modulebar-licon" />
                        @else
                            <x-ui.icon :name="$tab['icon'] ?? $groupIcon($tab['group'])" :size="14"
                                       :class="$groupTint($tab['group'])" />
                        @endif
                        {{ $tab['label'] }}
                    </span>
                </a>
            @endforeach
        @endif
    </nav>

    {{-- এই পর্দার নিজের কাজ — আগের বারের মতোই।

         ⚠️ স্ট্যাকটা রাখা **বাধ্যতামূলক**: দুইশোর বেশি পর্দা নিজের
         বোতাম এখানে পাঠায় (`crumb_actions`), আর বারটা বদলাতে গিয়ে
         ওগুলো ফেলে দিলে প্রতিটা পর্দার প্রধান কাজটাই উধাও হত। --}}
    <div class="flex shrink-0 items-center gap-4 text-xs" data-crumb-end>{{ \App\Core\Support\CrumbEnd::mark() }}@stack('crumb-end')</div>
    @stack('crumb_actions')
</div>
@endif
