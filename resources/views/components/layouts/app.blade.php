@php
    // ⭐ ট্যাবের নামে পণ্যের নাম — Managio-তে "Managio", বাকিতে "ABOS" (মালিক, ১৪ ডিসেম্বর ২০২৬)
    // ⓘ Adi-তে "Adi Corporation" (মালিক, ১৪ ডিসেম্বর ২০২৬: "অ্যাবস লেখা না থেকে আদি কর্পোরেশন")
    $brandTitle = match (config('abos.login_brand')) { 'managio' => 'Managio', 'adi' => 'Adi Corporation', default => 'UBOS' };
@endphp
{{--
    Application Shell — প্ল্যান সেকশন ১৫.১।

    একটাই শেল, সব ডিভাইসে। কোন অংশ দেখা যাবে সেটা শুধু CSS ঠিক করে —
    Blade-এ @if($isMobile) জাতীয় কিছু নেই এবং থাকবে না (সেকশন ২০.৭), কারণ
    সার্ভার স্ক্রিনের মাপ জানে না আর জানার দরকারও নেই।
--}}
{{--
    ── ⭐ পিক: খোলস ছাড়া কেবল ভিতরটা — মালিকের নিয়ম, ২৮ সেপ্টেম্বর ২০২৬ ──
    ⓘ শাখাটা এখানেই, কারণ এই এক ফাইল **৩০২টা পাতা** ব্যবহার করে — অন্য
    কোথাও বসালে প্রতিটা মডিউলে আলাদা করে বসাতে হত, আর একটা ভুলে গেলে
    ঐ পাতাটা পপআপে গোটা মেনুসহ আসত।

    ⛔ এখানে কেবল **আঁকা** বদলায়। অনুমতি, কোম্পানির ছাঁকনি, স্কোপ —
    কিছুই এই শাখা দেখে না ([[App\Core\Support\Peek]])।

    ⚠️ `x-ui.anchor-nav` ইচ্ছে করেই বাদ: ওটা গোটা পাতার নোঙর-পটি, আর
    পপআপের ভিতরে ওটা পাতার বাইরের জায়গায় নিয়ে যেত।
--}}
@if (\App\Core\Support\Peek::wanted())
    {{-- ⭐ একটাই মূল উপাদান, চিহ্নসহ — জানালা কেবল এটাই বসায়
         ([[App\Core\Support\Peek::FRAGMENT]])। ⚠️ ফর্মগুলোও এর **ভিতরে**:
         বাইরে থাকলে মূল উপাদান দুইটা হত, আর জানালা উত্তরটা ফিরিয়ে দিত। --}}
    <div data-peek-fragment>
        <div class="mx-auto w-full max-w-(--spacing-content-max)">
            @isset($header)
                <div class="mb-4">{{ $header }}</div>
            @endisset

            {{-- ⛔ ভুল শাখায় জমা থামলে কারণ আর বোতাম — পপআপেও ([[shell.branch-pin]]) --}}
            <x-shell.branch-pin />

            {{-- ⛔ "আপনি এখন X শাখায় লিখছেন" — পপআপের ফর্মেও (মালিক, ২০ নভেম্বর ২০২৬); "সব শাখা"-র ফিতা পেছনের পাতাতেই, এখানে নয় --}}
            @auth <x-shell.all-branches-view :banner="false" /> @endauth

            {{-- ⛔ কেন কাজটা হলো না — পাতার নিজের বাক্স না থাকলে এখানে, থাকলে চুপ ([[ui.errors]]; fe, ২৪ অক্টোবর ২০২৬) --}}
            <x-ui.errors :shown="$slot" />
            <x-ui.saved :shown="($header ?? '').$slot" />

            {{ $slot }}
        </div>

        {{-- ⓘ মেনুর ফর্মগুলো পাতার শেষে বসে (`form="<id>"` দিয়ে ডাকা হয়) —
             পিকেও ওগুলো লাগে, নাহলে ভিতরের সারি-মেনুর বোতামগুলো মৃত হত --}}
        @stack('detached-forms')
    </div>
@elseif (\App\Core\Support\ListPart::wanted())
    {{-- ⭐ তালিকার কেবল তালিকা-অংশ — খোঁজা, সাজানো, পাতা বদলানোয় পুরো পাতা নয় (মালিক, ২৩ নভেম্বর ২০২৬; [[ListPart]],
         [[list-swap.js]])। ⓘ ব্রাউজার এখান থেকে কেবল `data-list-part` চিহ্নের অংশগুলো নেয়; যোগফলের স্ট্যাক আলাদা ঘরে। --}}
    <div {{ \App\Core\Support\ListPart::FRAGMENT }}>
        <title>{{ isset($title) ? $title . ' — '.$brandTitle : $brandTitle }}</title>
        <main id="main">
            @isset($header)
                <div>{{ $header }}</div>
            @endisset
            {{-- ⛔ a reason without a field reaches the list part too ([[ui.errors]]; AReasonWithNoFieldStillReachesThePageTest) --}}
            <x-ui.errors :shown="$slot" />
            <x-ui.saved :shown="($header ?? '').$slot" />
            {{ $slot }}
        </main>
        <div data-list-foot-totals>@stack('list-totals')</div>
    </div>
@else
<!DOCTYPE html>
{{-- অ্যাকসেন্ট রংটা সার্ভারেই বসে, JavaScript-এ নয়। JS-এ করলে পাতাটা
     আগে ডিফল্ট রঙে আঁকা হত, তারপর বদলাত — প্রতিটা লোডে একবার ঝলকানি। --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      data-theme="{{ auth()->user()?->theme ?? 'light' }}"
      {{-- দশটা চেহারার যেটা বাছা, সেটা এখানে — একটাই জায়গা।

           পাতার কোনো অংশ জানে না সে কোন চেহারায় আছে, আর জানার কথাও
           নয়: যা বদলায় তা টোকেন, পাতার কোড নয়।

           attribute-টা থেকে যাচ্ছে যদিও টোকেনগুলো এখন ইনলাইনে আসে —
           কারণ কিছু নিয়ম রূপ ধরে বসে যা টোকেন নয় (খোলসের markup,
           রেলের আইটেমের গড়ন), আর পরীক্ষাগুলোও এটা ধরেই মেলায়। --}}
      data-ui="{{ \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)) }}"
      {{-- ⭐ দুই-কলামের টাকার ফর্ম (`<x-layouts.app two-column-form>`) — ১৫৩৬-এর নিচে মেনু রেলে বা ভাসমান, যাতে নকশার
           দুই কলাম মালিকের ১৩৬৬-এর পর্দায় ধরে ([[sidebar-state.js]]; মালিক আর fe, ২৪ অক্টোবর ২০২৬) --}}
      @if ($twoColumnForm ?? false) data-two-column-form @endif
      {{-- ⭐ লিকুইড গ্লাসে হালকা ছবি বাছা থাকলে লেখা কালো (iOS-এর মতো; [[glass-look.css]], মালিক ২ ডিসেম্বর ২০২৬) --}}
      @if (\App\Core\Support\GlassWalls::lightFor(auth()->user())) data-glass-light @endif
      {{-- ⭐ Material রূপের রঙের ধাঁচ — বেগুনি ডিফল্ট (M3 baseline), Google নীল, সবুজ … (মালিক, ৩ ডিসেম্বর ২০২৬; [[MaterialColors]], রং [[material-colors.css]]) --}}
      @if (\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)) === 'material') data-m3-color="{{ \App\Core\Support\MaterialColors::chosen(auth()->user()) }}" data-m3-rail="{{ \App\Core\Support\MaterialColors::railOf(auth()->user()) }}" @endif
      {{-- ⭐ ১৯২০-এর এক মাপ (মালিক, ২৮ নভেম্বর ২০২৬: "একটা মাপে রাখবা স্ক্রিনটা") — কেবল ABOS-এর তিন রূপে, যে পাতা চায় (`fit1920`);
           নকল রূপ (SAP, Dynamic…) নিজেদের আসল আচরণে থাকে। নিচের <head>-এর স্ক্রিপ্ট আর [[vite.config.js]]-এর fitUnits দেখুন। --}}
      @if (($fit1920 ?? false) && \App\Core\Support\Ui::foldsMenuGroups(\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)))) data-fit-1920 @endif
      {{-- ⭐ ফ্রেমের রং (সাদা · Redwood · Navy; মালিক, ২৩ নভেম্বর ২০২৬) — [[Accent::frame()]], রং `--frame-*`-এ; কেবল Navy রূপ পড়ে ([[tokens.css]]) --}}
      @if (\App\Core\Support\Accent::frame(auth()->user()?->accent) !== null) data-accent-frame="{{ auth()->user()?->accent }}" @endif
      {{-- ⭐ রঙিন মডিউল বন্ধ — সব মডিউল ব্র্যান্ডের এক রঙে (`tokens.css`-এর `[data-modules='calm']`; কোম্পানির সুইচ
           `system.colorful_modules`, ড্যাশবোর্ডের পরিকল্পনা §৩.৬) --}}
      @auth @unless ((bool) app(\App\Core\Services\SettingsService::class)->get('system.colorful_modules', true)) data-modules="calm" @endunless @endauth
      {{-- ⛔ "সব শাখা" = কেবল দেখা (মালিক, ২০ নভেম্বর ২০২৬; [[AllBranchesView]]) — চিহ্ন, ধূসর বোতামের কারণ, আর খোলা দরজার ঠিকানার
           ছাঁচ; [[all-branches-view.js]] এগুলো দেখে লেখার বোতাম ধূসর করে। ⓘ সার্ভারও থামায় ([[RefusesWritesInAllBranchesView]]) --}}
      {{-- ⭐ খসড়া — টাইপ করা লেখা ব্রাউজারে থাকে, জমা হয়েছিল কিনা সার্ভারকে জিজ্ঞেস করে ([[form-draft.js]], [[FormDraftController]]; গভীর অডিট ২১ ডিসেম্বর ২০২৬) --}}
      @auth data-draft="{{ json_encode(['user' => auth()->id(), 'url' => str_replace('00000000-0000-0000-0000-000000000000', '__T__', route('form_draft.state', '00000000-0000-0000-0000-000000000000', false)), 't' => __('core.draft')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" @endauth
      @auth @if (app(\App\Core\Services\AllBranchesView::class)->on(auth()->user())) data-all-branches-view data-all-branches-hint="{{ __('core.all_branches.hint') }}" data-all-branches-allow="{{ json_encode(app(\App\Core\Services\AllBranchesView::class)->allowedPathPatterns(), JSON_UNESCAPED_SLASHES) }}" @endif @endauth

      {{--
          চলতি রূপের টোকেনগুলো — সার্ভারে বাছাই করে, কেবল একটার।

          ── কী বদলাল, আর কেন ────────────────────────────────────────
          আগে দশটা রূপের সব টোকেন স্টাইলশিটে যেত, আর ব্রাউজার
          `[data-ui]` দেখে একটা বেছে নিত। অর্থাৎ যিনি Navy চালান
          তিনিও Odoo, Fiori ও Linear-এর রং প্রতিবার নামাতেন।

          সার্ভার জানে মানুষটা কোন রূপে ও কোন থিমে আছেন, তাই বাছাইটা
          এখানেই হয় — নিচে যায় ষাটের মতো ঘোষণা, দশ সেটের বদলে একটা।

          ── আর একটা লড়াইও মিটল ──────────────────────────────────────
          CSS-এ রূপ ও গাঢ় থিমের মধ্যে নির্দিষ্টতার তিন স্তরের নিয়ম
          ছিল — (০,১,০) রূপ, (০,২,০) গাঢ়, (০,৩,০) রূপের নিজের গাঢ়।
          একটা ভুল করলে রং নীরবে অন্যটা হয়ে যেত। মিলিয়ে দেওয়াটা এখন
          সার্ভারে হয়, তাই লড়াইটাই আর নেই।
      --}}
      {{-- ⭐ রূপের রং আর inline নয় — `<head>`-এর `<style data-look>`-এ, আলো আর অন্ধকার আলাদা ([[LookRegistry::sheetForUser()]]);
           inline থাকলে "ফোনের মতো" বাছা মানুষের পাতা যন্ত্র অন্ধকারে গেলেও সাদা থাকত। ⓘ কেবল প্রিভিউ (নিজের হাতে চাওয়া এক থিম) inline-এ থাকে। --}}
      style="{{ \App\Core\Support\Accent::styleFor(auth()->user()?->accent ?? \App\Core\Support\Accent::DEFAULT) }}{{ \App\Core\Support\LookPreview::style(auth()->user()?->theme ?? 'light') }}{{ \App\Core\Support\GlassPrefs::style(auth()->user()) }}">
<head>
    <meta charset="utf-8">

    {{-- এই লাইনটা ছাড়া মোবাইল ব্রাউজার ৯৮০px চওড়া একটা কাল্পনিক ডেস্কটপ
         ধরে নেয় আর কোনো media query কাজ করে না (সেকশন ২০.১)। --}}
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <x-view-transition-quiet />
    <x-bangla-font />

    {{-- ⭐ ১৯২০-এর এক মাপ: পাতা সবসময় ১৯২০ চওড়ায় সাজানো, জানালার মাপে পুরোটা একসাথে বড়-ছোট (zoom) — ব্রাউজারে জুম করলে
         কিছু ভাঙে না, চাপে না, ফাঁকা হয় না। vh/vw এই মাপে আনতে --fit-vh/--fit-vw ([[vite.config.js]] fitUnits)।
         নকশার পাতা অন্তত ১৯২০×১০০০ — জানালা চওড়ায় বা উচ্চতায় যেটা কম পড়ে সেটা ধরে ছোট হয়, তাই কোনো ঘর ভিতরের স্ক্রলে লুকায় না;
         ১২৮০-এর নিচে (ফোন, ট্যাবলেট, ১৫০%-এর বেশি জুম) আগের মতো ফোনের নকশা — সেখানে media query-গুলো আসল জানালা মাপে।
         ⓘ ব্লক করা (defer নয়), যাতে প্রথম আঁকাতেই ঠিক মাপ — পরে বসালে পাতা একবার লাফাত। কোড public/fit-1920.js-এ, inline নয়
           (কাউন্টারে শূন্য inline স্ক্রিপ্ট); কেবল যে পাতা চায় সেখানেই। --}}
    @if ($fit1920 ?? false)
    <script @nonce src="{{ asset('fit-1920.js') }}?v={{ @filemtime(public_path('fit-1920.js')) }}"></script>
    @endif

    <title>{{ isset($title) ? $title . ' — '.$brandTitle : $brandTitle }}</title>

    {{-- ⭐ Managio-তে ট্যাবের আইকন Managio-র (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
    @if (config('abos.login_brand') === 'managio')
        <link rel="icon" href="{{ asset('brand/managio/favicon.svg') }}?v=final-13dec" type="image/svg+xml">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @endif

    {{-- ⭐ রিয়েল-টাইম সিঙ্ক — পাতা কোন মুহূর্তের তথ্য দেখাচ্ছে, আর জিজ্ঞাসার চাবি ([[LiveStamp]], মালিক, ১০ অক্টোবর ২০২৬) --}}
    @if (auth()->check() && \App\Core\Support\CompanyContext::id() !== null)
        @php
            $live = app(\App\Core\Services\LiveStamp::class);
            $liveCompany = (int) \App\Core\Support\CompanyContext::id();
        @endphp
        <meta name="abos-live"
              content="{{ route('live.pulse', ['key' => $live->key($liveCompany)]) }}"
              data-stamp="{{ $live->read($liveCompany) }}"
              data-message="{{ __('live.fresh') }}"
              data-action="{{ __('live.refresh') }}">
    @endif
    {{-- ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — কোম্পানির নীতির মিনিট আর "আছি"-র ঠিকানা (লগইনের নমুনা, পর্দা ২৬; [[IdleClock]],
         [[idle-watch.js]])। ⓘ কেবল যে সেশনে সার্ভারের ঘড়ি চলছে — নীতি ০ হলে, অ্যাপের ভিতরের ওয়েব-জানালায়, বা লগইনের দরজা না
         পেরোনো সেশনে নেই; নইলে পাতা অকারণে ফিরে খুলত। --}}
    {{-- ⓘ মিনিট এখন প্রত্যেকের নিজের, কোম্পানির সর্বোচ্চ পর্যন্ত (মালিক, ৮ ডিসেম্বর ২০২৬; [[IdleClock::minutesFor()]]) --}}
    {{-- ⛔ ব্লক, এক-লাইনের নয় — এক-লাইনের ধাঁচটা পরের ব্লকটাকে গিলে ফেলে ($navPlacement হারায়, ৩ ডিসেম্বর ২০২৬-এর একই ফাঁদ) --}}
    @php
        $abosIdleMinutes = auth()->check() && request()->hasSession() && app(\App\Core\Security\IdleClock::class)->running(request())
            ? app(\App\Core\Security\IdleClock::class)->minutesFor(auth()->user())
            : 0;
    @endphp
    @if ($abosIdleMinutes > 0)
        <meta name="abos-idle"
              content="{{ route('idle.alive') }}"
              data-minutes="{{ $abosIdleMinutes }}"
              data-token="{{ csrf_token() }}">
    @endif
    {{-- ⭐ CSS চার ধাপে, ঠিক এই ক্রমে — base.css, নিজের রূপ, নিজের পাতা, app.css ([[PageCss]]; কেন এই ক্রম, সেখানে) --}}
    @vite([\App\Core\Support\PageCss::HEAD, ...\App\Core\Support\PageCss::look(\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)))])
    {{-- ⓘ কাউন্টার মোডের সারি ([[x-shell.counter-strip]]) যেকোনো পাতায় বসে, আর তার চেহারা কাউন্টারের CSS-এ — তাই মোড চালু থাকলে সেটাও (একবারই) --}}
    @if (\App\Core\Support\CounterMode::wanted())
        <x-page-css name="counter" />
    @endif
    @stack('page-css')
    {{-- ⭐ পাতার নিজের JS app.js-এর আগে — মডিউল লেখার ক্রমে চলে, তাই Alpine চালু হওয়ার আগেই নামগুলো বসে ([[x-page-js]]; D-01) --}}
    @stack('page-js')
    @vite([\App\Core\Support\PageCss::BODY, 'resources/js/app.js'])
    {{-- ⓘ স্টাইলশিটের পরে — `:root:root` (০,৩,০) এমনিতেই জেতে, ক্রমটা কেবল বাড়তি নিশ্চয়তা --}}
    @if (\App\Core\Support\LookPreview::style(auth()->user()?->theme ?? 'light') === null)
        <style data-look @nonce>{!! \App\Core\Support\LookRegistry::sheetForUser(auth()->user()?->ui) !!}</style>
        {{-- ⭐ টপ বারে কোম্পানির নামের ফন্ট আর রং — কোম্পানির সেটিং, কেবল বাছা ফন্টের @font-face ([[BarName::css()]]; মালিক, ২০ ডিসেম্বর ২০২৬) --}}
        <style data-bar-name @nonce>{!! \App\Core\Support\BarName::css() !!}</style>
    @endif

    {{--
        মাউস পৌঁছালেই পাতাটা আনা শুরু — ক্লিকের অপেক্ষা নয়।

        ── কেন এটা লাগল ────────────────────────────────────────────────
        সার্ভার একটা পাতা ১৩০ মিলিসেকেন্ডে দেয়, সেটা ধীর নয়। কিন্তু
        ABOS-এর প্রতিটা ক্লিকে গোটা পাতা নতুন করে আসে, আর ওই ১৩০
        মিলিসেকেন্ড ফাঁকা পর্দা হিসেবে চোখে পড়ে। ব্যবহারকারী তুলনা করেন
        এমন সফটওয়্যারের সাথে যেখানে ক্লিকে শুধু ভেতরটা বদলায়।

        মেনুর উপর মাউস আসা আর ক্লিক পড়ার মাঝে গড়ে ২০০ মিলিসেকেন্ড থাকে।
        eagerness: moderate ঠিক ওই সময়টাতেই আনা শুরু করে, তাই ক্লিক পড়ার
        সময় পাতাটা ব্রাউজারের হাতেই থাকে।

        ── কোনগুলো বাদ, আর কেন ─────────────────────────────────────────
        prefetch মানে সার্ভারে সত্যিকারের একটা GET যায়। যে ঠিকানাগুলো
        শুধু দেখায় না, কিছু করে বা ভারী কাজ করে, সেগুলো মাউস ছুঁলেই
        চলে গেলে ভুল হত:

          • ছাপার পাতা — mPDF পুরো কাগজ বানায়, শুধু হাত সরে গেলেই নয়
          • সংযুক্তি ও storage — ফাইল নামানো শুরু হয়ে যেত
          • export=csv — ওটাও ফাইল, আর তালিকা পুরোটা টানে
          • login/logout — সেশনের সাথে খেলা চলে না

        নতুন কোনো লিংক যদি দেখানো ছাড়া আর কিছু করে, তাতে
        data-no-prefetch বসালেই সে বাদ পড়ে — নিচের শেষ নিয়মটা তা ধরে।
        prerender নয়, prefetch — prerender পাতার JavaScript-ও চালিয়ে
        ফেলত, আর তখন "দেখা" আর "করা"-র সীমারেখা ঝাপসা হয়ে যেত।

        যে ব্রাউজার এটা বোঝে না সে চুপচাপ উপেক্ষা করে; কিছুই ভাঙে না।
    --}}
    <script type="speculationrules" @nonce>
    {
        "prefetch": [{
            "where": {
                "and": [
                    { "href_matches": "/*" },
                    { "not": { "href_matches": "/sales/print/*" } },
                    { "not": { "href_matches": "/hr/payslips/*" } },
                    { "not": { "href_matches": "/hr/payroll/*/payslips" } },
                    { "not": { "href_matches": "/hr/payroll/*/bank-file" } },
                    { "not": { "href_matches": "/attachments/*" } },
                    { "not": { "href_matches": "/storage/*" } },
                    { "not": { "href_matches": "/login" } },
                    { "not": { "href_matches": "/logout" } },
                    { "not": { "href_matches": { "pathname": "/*", "search": "*export=*" } } },
                    { "not": { "selector_matches": "[data-no-prefetch]" } },
                    { "not": { "selector_matches": "[download]" } },
                    { "not": { "selector_matches": "[target=_blank]" } }
                ]
            },
            "eagerness": "moderate"
        }]
    }
    </script>
</head>

<body class="flex min-h-dvh flex-col">
    {{-- মোবাইলে সাইডবার লুকানো থাকে; এই লিংকটা কি-বোর্ড ব্যবহারকারীকে
         সরাসরি কাজের জায়গায় নিয়ে যায় (সেকশন ১৫.২০)। --}}
    <a href="#main"
       class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50
              focus:rounded-(--radius-field) focus:bg-(--color-brand-500) focus:px-4 focus:py-2
              focus:text-(--color-ink-inverse)">
        {{ __('core.a11y.skip_to_content') }}
    </a>

    @php
        /*
         * মেনুটা বাঁয়ে না উপরে — চেহারা ঠিক করে।
         *
         * ── কেন এই একটা সিদ্ধান্ত PHP-তে, CSS-এ নয় ────────────────
         * বাকি সবটা টোকেন দিয়ে হয়: রং, ধার, ঘনত্ব, সারির উচ্চতা।
         * কিন্তু "মেনু কোথায় বসবে" CSS-এর কথা নয় — বাঁয়ের রেল আর
         * উপরের পটি দুইটা আলাদা markup।
         *
         * ── কেন এটা "পর্দা তার থিম জানে" নিয়মটা ভাঙে না ─────────────
         * এটা পর্দা নয়, **শেল**। শেলের কাজই খোলসটা ঠিক করা, আর
         * ভেতরের ২৫২টা পাতার একটাও এই লাইনটার কথা জানে না — ওরা
         * আগের মতোই কেবল `$slot`-এ বসে।
         */
        /*
         * খোলসটা কোন কোড-রূপের — স্কিন হলে তার গোড়ার রূপটা।
         *
         * `Ui::nav()`-কে সরাসরি `ui` ঘরটা দিলে একটা `public_id` পেয়ে
         * সে ডিফল্টে নামত, আর Odoo-র উপর দাঁড়ানো কোম্পানির রূপ
         * Odoo-র রং নিয়ে Navy-র খোলসে বসত।
         */
        $shellLook = \App\Core\Support\LookRegistry::lookFor(
            \App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)
        );

        $navPlacement = \App\Core\Support\Ui::nav($shellLook);

        /*
         * এই পর্দার শিরোনাম ও বোতামগুলো কোথায় বসে।
         *
         * `bar` — পুরো-চওড়া একটা পটিতে, পাতার কলামের বাইরে (D365,
         * Fiori, NetSuite)। `inline` — পাতার ভেতরে, লেখার সাথে এক
         * প্রান্তে (Odoo, Redwood, আর ABOS-এর নিজের তিনটা)।
         *
         * ১০৪টা পর্দা আগের মতোই `header` স্লটে পাঠায়; কেবল সেটা
         * কোথায় আঁকা হবে তা এখানে ঠিক হয়।
         */
        $commandPlacement = \App\Core\Support\Ui::commands($shellLook);

        /*
         * উপরের দ্বিতীয় পটিতে কী বসে — আর আদৌ বসে কি না।
         *
         * আগে শর্তটা ছিল `$navPlacement === 'top'`, অর্থাৎ "মেনু উপরে
         * হলেই মডিউলের তালিকা"। তাতে Salesforce-এ **দুইটা** পটি বসত:
         * আমাদের মডিউল-তালিকা, আর ওর নিজের অবজেক্ট-ট্যাব — যেটা
         * Lightning-এ কখনো হয় না।
         *
         * এখন প্রতিটা রূপ নিজে বলে দেয়, আর `none` মানে পটিটা আঁকাই হয়
         * না। কারণগুলো [[Ui::topnav()]]-এ।
         */
        $topnavShape = \App\Core\Support\Ui::topnav($shellLook);

        /*
         * কাগজের ধাপের পটি — কেবল যে রূপ ওটা চায়, আর যে পর্দা ধাপ
         * পাঠিয়েছে, দুইটা একসাথে হলে।
         *
         * পর্দা ধাপ না পাঠালে কিছুই আঁকা হয় না — একটা খালি পটি
         * "কিছু লোড হয়নি" বলে পড়ে, আর প্রতিটা তালিকায় ধাপ থাকেও না।
         */
        $bandShape = \App\Core\Support\Ui::band($shellLook);
    @endphp

    {{-- ⭐ কাউন্টার মোড — মেনু, বার, মডিউলের সারি, ফুটার নেই; উপরে কেবল পাতলা সারি ([[CounterMode]]; মালিক, ২৬ নভেম্বর ২০২৬) --}}
    @php $counter = \App\Core\Support\CounterMode::wanted(); @endphp
    @if ($counter)
        <x-shell.counter-strip :title="$title ?? ''" />
    @endif

    {{-- প্রিভিউয়ের পটি সবার আগে — Redwood-এর ইটরঙা পটিরও উপরে, কারণ
         "আপনি যা দেখছেন সেটা আসল নয়" কথাটা রূপের সাজসজ্জার চেয়ে বড়। --}}
    <x-shell.preview-bar />

    {{-- সবকিছুর উপরে — Redwood-এর ৪px ইটরঙা পটি। --}}
    <x-shell.chrome region="above-all" :menu="$menu ?? []" />

    {{-- ⭐ পুরো চওড়া বার — SAP Fiori shell bar (ওয়েবের মান ধাপ ২, মালিকের আদেশ "100% int. standard", ২০ অক্টোবর ২০২৬)।
         `rail` রূপে বারটা সাইডবারের উপরে, পর্দার এক প্রান্ত থেকে অন্য প্রান্ত; লোগো বারের ভেতরে, রেলে আর নয়।
         ⛔ আগে বারটা পাতার কলামের ভেতরে ছিল, তাই রেলের পাশে কাটা দেখাত আর লোগো দুই জায়গায় ভাগ হত। --}}
    @php $fullBar = $navPlacement === 'rail' && ! $counter; @endphp
    @if ($fullBar)
        {{-- ⓘ `over-rail` — "≡" রেলের কলামে, আর ⊞ সব মডিউল বারে (মালিক, ২১ অক্টোবর ২০২৬; [[shell.topbar]]) --}}
        <x-shell.topbar :menu="$menu ?? []" over-rail />
        {{-- ⓘ সতর্কবাণীর ফিতা আর এখানে নয় — নিচে কাজের কলামের মাথায় (মালিক, ৬ নভেম্বর ২০২৬) --}}
    @endif

    {{-- ⓘ কাউন্টার ট্যাবে উপরে কাউন্টারের পট্টি আর নিচে কোনো বার নেই — সারিটা বাকি জায়গাটুকুই নেয় (flex-1), পুরো পর্দা (min-h-dvh) নয়;
         নইলে পট্টির ৪৪px নিচে উপচে পাতা স্ক্রল করত (navy/blue, নমুনার পাশে রেখে দেখা, ২৯ নভেম্বর ২০২৬) --}}
    <div @class(['flex flex-1', 'min-h-dvh' => ! $fullBar && ! $counter])@if ($counter) data-counter-wrap @endif>
        {{-- বাঁ পাশের তালিকা — `rail` আর `quiet`, দুইটাতেই।

             দুইটার তফাত তালিকায় নয়, **উপরে**: `rail` তালিকার সাথে
             একটা টপবারও রাখে, `quiet` রাখে না। তাই শর্তটা "রেল কি না"
             নয়, "উপরে বার আছে কি না" — আর সেটা নিচে আলাদা করে বলা। --}}
        @if (! $counter && in_array($navPlacement, ['rail', 'quiet'], true))
            <x-shell.sidebar :menu="$menu ?? []" :under-bar="$fullBar" />
        @endif

        <div class="flex min-w-0 flex-1 flex-col">
            {{-- `quiet` ছাড়া সব রূপে উপরের বার।

                 ── কেন একটা রূপে বারটা একেবারেই থাকে না ──────────────
                 Linear-এর পরিচয়টাই ওই বারের **অনুপস্থিতি** — পাতা
                 পর্দার একদম উপর থেকে শুরু হয়। বারটা রেখে কেবল রং
                 বদলালে যা দাঁড়ায় সেটা Linear নয়, Linear-এর রঙে আঁকা
                 আর সবাই।

                 বারের নিয়ন্ত্রণগুলো মুছে যায়নি — `chrome/linear.blade.php`
                 ওগুলো সাইডবারের পায়ে বসায়।

                 ── কিন্তু সরু পর্দায় বারটা থাকতেই হয় ─────────────────
                 সাইডবার `lg:flex` (১০২৪px+), bottom-nav `md:hidden`
                 (৭৬৮px-এর নিচে)। বারটা একেবারে তুলে নিলে **৭৬৮–১০২৩px-এ
                 কোনো নেভিগেশনই থাকত না**।

                 তাই `quiet`-এ বারটা আসে `narrow` হয়ে — `lg:hidden`,
                 অর্থাৎ ঠিক ততটুকু চওড়ায় যতক্ষণ সাইডবার নেই। Linear
                 নিজেও সরু পর্দায় হেডার দেখায়, তাই নকলটা ভাঙে না। --}}
            @if ($counter)
                {{-- ⓘ কাউন্টার মোড — বার নেই --}}
            @elseif ($navPlacement === 'quiet')
                <x-shell.topbar :menu="$menu ?? []" narrow />
            @elseif ($navPlacement !== 'rail')
                <x-shell.topbar :menu="$menu ?? []" />
            @endif

            {{-- ⭐ খুব জরুরি নোটিশ কাজের কলামের মাথায়, সব রূপে — মডিউল বার আর মেনু অটুট থাকে (মালিক, ৬ নভেম্বর ২০২৬: "5টি খসড়া
                 ভাউচার এখনো পোস্ট হয়নি ei doroner notice … modiulebar menubar er na venge dekhabe"); কম জরুরি ঘোষণা ফুটারে চলমান
                 ([[shell.statusbar]])। ⛔ আগে `rail` রূপে ফিতাটা বারের নিচে পুরো চওড়ায়, রেল আর মেনুকে নিচে ঠেলে দিত।
                 ⭐ মালিক, ১৮–১৯ নভেম্বর ২০২৬: পাতার উপরে আর কোনো ফিতা নয় — "সারাদিন এইখানে বসে থাকাটা জায়গাটাও আটকে রাখে"। ফিতার সারিগুলো
                 এখন খোলার সময়ের মাঝখানের পপআপে ([[shell.day-check]] — ভেতরে [[shell.notice-banner]]), আর নিচের চলন্ত বারে ঠিক না হওয়া পর্যন্ত। --}}
            {{-- ⭐ খোলার সময়ের মাঝখানের পপআপ — জরুরি খবর, দিন বা মাস বন্ধ হয়নি; কেটে দেওয়া যায়, কিছু আটকায় না (মালিক, ১৮–১৯ নভেম্বর ২০২৬) --}}
            <x-shell.day-check />
            <x-shell.platform-view-as />


            @if (! $counter && $topnavShape !== 'none')
                <x-shell.topnav :menu="$menu ?? []" :shape="$topnavShape" />
            @endif

            @if ($bandShape === 'chevrons')
                <x-shell.process-band :stages="$processBand ?? []" />
            @endif

            {{--
                টপবারের নিচের বার — টপবার পুরো অ্যাপের, এটা এই মডিউলের।

                ── কেন দুইটা সম্ভাবনা, ১৩ সেপ্টেম্বর ২০২৬ ──────────────────
                ⭐ মালিকের চাওয়ায় বারটা এখন **চলতি মডিউলের পর্দাগুলোর
                ট্যাব সারি** (`modulebar`) — আগের breadcrumb নয়। সেটা
                বলত "আমি কোথায়"; এটা তার সাথে বলে "পাশে আর কী আছে"।

                ⛔ **কেবল ABOS রূপে**, বাকি সাতটায় নয় — মালিকের স্পষ্ট
                নির্দেশ (১৩ সেপ্টেম্বর ২০২৬): *"তুমি শুধু ABOS theme-এ কাজ
                করবে, অন্যগুলোতে না।"*

                ⓘ কোডে ABOS-এর নাম `navy` (`core.ui.navy` অনুবাদে "ABOS",
                আর ব্লার্ব *"An ABOS original — the brand teal"*)। ⚠️ নামটা
                বদলানো হয়নি ইচ্ছাকৃতভাবে — `Ui::DEFAULT` ও ব্যবহারকারীদের
                সংরক্ষিত `ui` ঘরে ওটাই বসা, আর নাম বদলালে সবার রূপ নীরবে
                ডিফল্টে নেমে যেত।

                ⓘ বাকি রূপগুলো আগের breadcrumb-ই পায়, অর্থাৎ এই বদলে
                তাদের কিছুই বদলায়নি। ⭐ আর তার একটা পার্শ্ব-লাভও আছে:
                `salesforce` ও `suite` নিজেরাই একটা ট্যাব সারি আঁকে
                (`chrome/*`-এর `page-head`), তাই ওখানে এটা বসালে দুইটা
                ট্যাব বার হত — একটার নিচে আরেকটা।
            --}}
            @if ($counter)
                {{-- ⓘ কাউন্টার মোড — মডিউলের সারি নেই --}}
            @elseif (in_array(\App\Core\Support\Ui::pathBar($shellLook), ['modulebar', 'collapsed'], true))
                {{-- ⓘ `collapsed` ("ABOS"): একই বার, কিন্তু কেবল মেনু গুটালে — খোলা মেনুর সময় [[abos-look.css]] লুকায় --}}
                <x-shell.modulebar :menu="$menu ?? []" />
            @elseif (\App\Core\Support\Ui::pathBar($shellLook) === 'crumbs')
                <x-shell.crumbbar :menu="$menu ?? []" />
            @endif

            {{-- নিচের প্যাডিং যা যা ঢেকে রাখে তার সমষ্টির চেয়ে বেশি:
                 মোবাইলে bottom nav, বড় স্ক্রিনে স্থির স্ট্যাটাস বার। ঠিক
                 সমান দিলে শেষ বোতামটা বারের গা ঘেঁষে থাকে আর আঙুল দিয়ে
                 টিপতে গেলে ভুলে nav-এ চাপ পড়ে। --}}
            {{-- min-w-0 — flex আইটেমের ডিফল্ট min-width: auto মানে সে
                 নিজের কনটেন্টের চেয়ে সরু হতে রাজি নয়। ভেতরে একটা চওড়া
                 টেবিল থাকলে main ওই টেবিলের প্রস্থ নিয়ে নিত, আর পুরো
                 পাতাটাই আড়াআড়ি স্ক্রল করত — টেবিলের নিজের overflow-auto
                 তখন কিছুই করতে পারত না, কারণ সমস্যাটা তার উপরে।

                 হিসাবের ছকে ৩৭৫px-এ ৯১px উপচে পড়ছিল ঠিক এই কারণে।
                 টুলবারের সার্চ ঘরে একই সমস্যা আগেও ধরা পড়েছিল। --}}
            {{-- ছাপার মাথা — শুধু কাগজে।

                 পর্দায় কোম্পানি ও শাখা টপবারে দেখা যায়, তাই সেখানে
                 এটা লাগে না। কিন্তু কাগজে ওই টপবারটা যায় না, আর তখন
                 একটা বকেয়ার তালিকা হাতে নিয়ে বলা যায় না ওটা কোন
                 প্রতিষ্ঠানের, কোন শাখার, কবেকার — দুইটা ডিপো এক অফিসে
                 হলে কাগজদুটো আলাদা করার কোনো উপায় থাকে না।

                 তারিখটাও দরকার: "এই বকেয়া কবেকার" প্রশ্নের উত্তর কাগজে
                 না থাকলে এক সপ্তাহ পরে কাগজটা আর কাজে লাগে না। --}}
            @php($printCompany = auth()->user()?->currentCompany)

            @if ($printCompany)
                <div class="hidden print:block print:mb-4 print:border-b print:border-black print:pb-2">
                    <p class="print:text-base print:font-bold">{{ $printCompany->name() }}</p>

                    <p class="print:text-xs">
                        @if ($printBranch = auth()->user()?->currentBranch)
                            {{ $printBranch->name() }} ·
                        @endif
                        {{ __('core.print.printed_at') }}: {{ \App\Core\Support\DateFormat::formatWithTime(now()) }}
                    </p>
                    @stack('print-filters')
                </div>
            @endif

            {{-- রূপের নিজের পাতা-মাথা — NetSuite-এর নেভি শিরোনাম।
                 যে রূপের কিছু নেই তার জন্য কিছুই আঁকে না। --}}
            @unless ($counter)
                <x-shell.chrome region="page-head" :menu="$menu ?? []" />
            @endunless
            {{-- ⭐ পথ-বার না আঁকা রূপে পাতার ডান-প্রান্তের লিংক এখানে, ডানে ([[CrumbEnd]]) --}}
            @if (! \App\Core\Support\CrumbEnd::shown() && trim($__env->yieldPushContent('crumb-end')) !== '')
                <div class="flex justify-end gap-4 px-3 pt-2 text-xs md:px-5 print-hide" data-crumb-end>@stack('crumb-end')</div>
            @endif
            {{-- ⭐ প্ল্যাটফর্মের ঘোষণার ফিতা — পথের (breadcrumb) নিচে, পথ সবার উপরে থাকে (মালিক, ১৬ ডিসেম্বর ২০২৬); কাউন্টারেও দেখায় --}}
            <x-shell.platform-announcements />

            {{--
                কাজের পটি — কেবল যে চেহারাগুলো ওটা চায়।

                ── কেন এটা `<main>`-এর বাইরে ────────────────────────────
                ভেতরে রাখলে ওটা `max-w-(--spacing-content-max)` কলামের
                ভেতরেই বসত, আর তখন "পুরো-চওড়া" কথাটার কোনো মানে থাকত না।
                D365-এর কমান্ড বার পর্দার এক ধার থেকে আরেক ধার পর্যন্ত
                যায় — সেটাই তাকে chrome বানায়, কনটেন্ট নয়।

                ── আঠালো নয়, ইচ্ছাকৃতভাবে ───────────────────────────────
                উপরে ইতিমধ্যেই দুইটা আঠালো পটি (টপবার ও ব্রেডক্রাম্ব)।
                তৃতীয়টা আটকালে ছোট ল্যাপটপে প্রায় ১৬০px স্থায়ীভাবে চলে
                যেত, আর যে তালিকা দেখতে মানুষ এসেছেন সেটার জন্য থাকত
                বাকিটুকু। ঘন চেহারাগুলোই এই পটিটা চায় — ওদের ব্যবহারকারী
                সারি গুনছেন, তাই জায়গাটা তাঁদেরই বেশি দরকার।
            --}}
            @if ($commandPlacement === 'bar')
                @isset($header)
                    <div data-command-strip
                         class="shrink-0 border-b border-(--color-border)
                                bg-(--color-toolbar) px-3 py-2 md:px-5 print-hide">
                        {{ $header }}
                    </div>
                @endisset
            @endif

            {{-- ⚠️ উপরের ফাঁকটা অর্ধেক — মালিকের নির্দেশ (৩ সেপ্টেম্বর ২০২৬):
                 *"mark kora faka jayga zoto tuku paro komaw"*।

                 ── কেন এখানে, পাতায় নয় ──────────────────────────────────
                 ব্রেডক্রাম্বের পটি আর প্রথম কার্ডের মাঝের ফাঁকা জায়গাটা
                 **কোনো পাতার নিজের নয়** — এটা লেআউটের `pt`। এক পাতায়
                 ঠিক করলে বাকিগুলো আলাদা দেখাত, আর কেউ পরে ভাবতেন কোনটা
                 ঠিক।

                 ⚠️ শূন্য করা হয়নি: পটিটা আঠালো, আর কার্ড একদম গা ঘেঁষে
                 বসলে স্ক্রল করার সময় **কার্ডের উপরের কিনারা পটির নিচে
                 সেঁটে যেত** — দেখে মনে হত কাটা পড়েছে। এক ধাপই যথেষ্ট।

                 ⓘ পাশে-নিচে অপরিবর্তিত; কেবল উপরের ফাঁকটাই মার্ক করা
                 হয়েছিল, আর যেটা চাওয়া হয়নি সেটা বদলানো হয়নি। --}}
            {{-- ⭐ the open module's own colour, for the coloured page title in the ABOS looks (owner "ok", 24 Nov 2026, sample
                 9VVoe6uQ v2) — [[PageAccent]]; only a variable, so no other look changes a pixel. --}}
            <main id="main"
                  @class(['min-w-0 flex-1 px-3 pt-2',
                          'pb-[calc(var(--spacing-bottom-nav)+1.5rem)] md:px-5 md:pb-[calc(var(--spacing-status-bar)+1.5rem)] lg:px-6' => ! $counter,
                          'pb-3 md:px-4' => $counter])
                  @if ($pageAccent = \App\Core\Support\PageAccent::style($menu ?? null)) style="{{ $pageAccent }}" @endif
                  tabindex="-1">
                {{-- কনটেন্টের সর্বোচ্চ প্রস্থ — সেকশন ২০.১। বড় স্ক্রিনে
                     টেনে লম্বা নয়; জায়গা বাড়লে কলাম বাড়ে, লাইন নয়। --}}
                {{-- ⭐ ১০৮০p নিয়ম (মালিক, ২ অক্টোবর ২০২৬): *"sob porda 1080p korbe mendetory"* — কলামের
                     ১৬০০px সীমা তোলা হলো। ⚠️ সাইডবার গুটালে (১৯২০-এ জায়গা ~১৭৯০px) সীমাটা দুই পাশে
                     ~৯৫px করে ফাঁকা রাখত — মাপা: tools/screen-sweep-1080.py --sidebar collapsed, ২৯২-র ২৯২টা
                     পাতায় খোলসের কলাম ১৬০০/১৭৮৯px = ৮৯.৫%; সীমা তুলে মাপলে ২৯০টা ঠিক। ⓘ পপআপের (পিক) সীমা উপরে আলাদা, অক্ষত। --}}
                <div class="w-full">
                    {{-- ⓘ যন্ত্রের সতর্কতার হলুদ ব্যানার (১০ অক্টোবর) এখানে আর বসে না — মালিক, ১১ অক্টোবর ২০২৬: নোটিশ নিচের
                         চলন্ত বারেই ([[StatusNotices::forTicker()]]) --}}

                    {{-- ⓘ পাতার উপরে পথ · তারিখ · কোম্পানি · শাখার লাইন নেই, কোনো পাতাতেই (মালিক, ২৪ নভেম্বর ২০২৬: "সব জায়গা থেকে এগুলা উঠায় দিতে বলছি") --}}
                    @if ($commandPlacement !== 'bar')
                        @isset($header)
                            <div class="mb-4">{{ $header }}</div>
                        @endisset
                    @endif

                    {{-- ফিওরির নোঙর-পটি — লম্বা রেকর্ডের অংশগুলোয় লাফানো।

                         শিরোনামের নিচে, লেখার উপরে: ঠিক যেখানে Fiori রাখে।

                         লেআউটে বসানো, প্রতিটা পাতায় নয় — কম্পোনেন্টটা পাতার
                         `<section>`-গুলো নিজেই পড়ে, তাই কোনো পাতাকে কিছু
                         জানাতে হয় না। দুইটার কম অংশ হলে সে নিজেই আঁকা বন্ধ
                         রাখে, ফলে তালিকার পর্দাগুলোয় কিছুই বসে না। --}}
                    <x-ui.anchor-nav />

                    {{-- ⭐ "সব শাখা" — কাজ করতে শাখা বাছার স্পষ্ট বার (গভীর অডিট ২১ ডিসেম্বর ২০২৬); কাউন্টারের নিজের বার আছে --}}
                    @unless ($counter)
                        <x-shell.all-branches-bar />
                    @endunless

                    {{-- ⭐ পাতায় কোনো h1 না থাকলে অদৃশ্য একটা, পাতার নামে — প্রতিটা পাতায় ঠিক একটা মূল শিরোনাম
                         (ওয়েব-মান ধাপ ২, ২০ অক্টোবর ২০২৬; [[PageHeading]])। ⓘ স্লট আগেই আঁকা, তাই দেখে বলা যায়। --}}
                    @unless (\App\Core\Support\PageHeading::present((string) ($header ?? ''), (string) $slot))
                        <h1 class="sr-only">{{ $title ?? $brandTitle }}</h1>
                    @endunless

                    {{-- ⛔ ফর্ম যে শাখায় খোলা, জমাও সেই শাখায় — থামলে কারণ আর "X-এই জমা দিন" বোতাম, একবারই, সব পাতায়
                         ([[shell.branch-pin]], RCV-0143, ec, ১৯ অক্টোবর ২০২৬) --}}
                    <x-shell.branch-pin />

                    {{-- ⛔ "সব শাখা — শুধু দেখার জন্য" ফিতা, বা একটা শাখা বাছা থাকলে ফর্মের মাথায় "আপনি এখন X শাখায় লিখছেন" — একটাই জায়গা,
                         সব রূপে (মালিক, ২০ নভেম্বর ২০২৬; [[shell.all-branches-view]]) --}}
                    @auth <x-shell.all-branches-view /> @endauth

                    {{-- ⭐ এক করা মডিউলের ড্যাশবোর্ডে সদস্যদের ট্যাব — হিসাব ও অর্থ, বিক্রয়, ক্রয় (মালিক, ২০ নভেম্বর ২০২৬; [[shell.merged-tabs]]) --}}
                    @auth <x-shell.merged-tabs :menu="$menu ?? []" /> @endauth

                    {{-- ⛔ কেন কাজটা হলো না — একবারই, সব পাতায় ([[ui.errors]]; fe, ২৪ অক্টোবর ২০২৬)। ⓘ slot আগে আঁকা: পাতার নিজের
                         বাক্স থাকলে সেটাই দেখায় আর এটা চুপ; না থাকলে (বিলের তালিকা, চালানের ভাড়া …) এটাই — ঘরহীন কারণ আর হারায় না --}}
                    <x-ui.errors :shown="$slot" />
                    {{-- ⭐ কাজটা হয়েছে — পাতা নিজে না বললে এখানে ([[ui.saved]]; অডিট A-10); কাউন্টারের নিজের জায়গা আছে --}}
                    @unless ($counter)
                        <x-ui.saved :shown="($header ?? '').$slot" />
                    @endunless

                    {{ $slot }}
                </div>
            </main>

            {{-- ── রূপের নিজের নিচের পট্টি ──────────────────────────────

                 ⓘ `<main>`-এর **বাইরে**, কিন্তু কাজের কলামের **ভিতরে** —
                 আর জায়গাটা ইচ্ছাকৃত। বাইরে, কারণ পট্টিটা কনটেন্টের সাথে
                 স্ক্রল করে চোখের আড়ালে যাওয়ার কথা নয়; কলামের ভিতরে,
                 কারণ ওটা **এই তালিকার** যোগফল, গোটা অ্যাপের নয় (সেটা
                 স্ট্যাটাস বার, আরও নিচে)।

                 ⚠️ পর্দা এখানে কিছু বসায় না। যে তালিকার যোগফল আছে সে
                 `@push` দিয়ে ঘোষণা করে, আর **দেখানো হবে কি না সেটা রূপ
                 ঠিক করে** — তাই "পর্দা তার রূপ জানে না" নিয়মটা টেকে।

                 ⓘ যে রূপের নিজের ফাইল নেই, তার জন্য এখানে কিছুই আঁকা
                 হয় না — `chrome` কেবল ফাইলটা থাকলে ডাকে। --}}
            @unless ($counter)
                <x-shell.chrome region="page-foot" :menu="$menu ?? []" />
            @endunless
        </div>
    </div>

    {{-- স্ট্যাটাস বার লেআউটের বাইরে, পর্দার একদম নিচে ও একদম বাঁ প্রান্ত
         থেকে। ভেতরের কলামে রাখলে সাইডবারের ডান পাশ থেকে শুরু হত, আর
         কনটেন্টের সাথে স্ক্রল করে চোখের বাইরে চলে যেত — অথচ কোন কোম্পানি
         ও কোন অর্থবছরে কাজ হচ্ছে সেটা সবসময় দেখা যাওয়ার কথা। --}}
    {{-- রূপের নিজের ভাসমান অংশ — Odoo-র পুরো-পর্দার লঞ্চার শিট।
         লেআউটের একদম বাইরে, কারণ ওটা গোটা পাতা ঢাকে। --}}
    <x-shell.chrome region="overlay" :menu="$menu ?? []" />

    {{-- ⓘ খোঁজা এখন টপবারের ঘরেই, ফল তার নিচে ([[shell.topbar]]; লাইভ-হটফিক্স, ২১ অক্টোবর ২০২৬) — নিচের নেভ আর
         Ctrl+K/"/" একই `open-command-center` পাঠায়, টপবারের ঘর শোনে। আলাদা পুরো-পাতার প্যালেট আর নেই। --}}

    {{-- পিকের জানালা — একবারই, গোটা অ্যাপের জন্য। ⓘ [[command-center]]-এর
         পাশে, কারণ দুইটাই পাতার নয়, খোলসের অংশ। --}}
    {{-- ⓘ কোম্পানির সুইচ বন্ধ থাকলে জানালাটাই বসে না — তখন প্রতিটা লিংক
         আগের মতো সাধারণ লিংক (`system.document_peek`, ২ অক্টোবর ২০২৬) --}}
    @if (\App\Core\Support\Peek::enabled())
        <x-shell.peek />
    @endif

    {{-- ছবি তোলার পর্দা — ছবির ঘর চারটা, পর্দাটা একটাই।
         ⓘ কমান্ড সেন্টারের মতোই সব রূপে বসে, কারণ ছবি আপলোডের ঘরও
         সব রূপে আছে। --}}
    <x-shell.scanner />

    @unless ($counter)
        <x-shell.statusbar />

        <x-shell.bottom-nav :menu="$menu ?? []" :launcher="$fullBar" />
    @endunless

    {{-- স্ক্রিনের নিজের স্ক্রিপ্ট — Alpine লোড হওয়ার পরে।

         কোনো স্ক্রিন যদি একটা Alpine কম্পোনেন্ট ফাংশন সংজ্ঞায়িত করে
         (যেমন জাবেদার যোগফল), সেটা এখানে বসে। মাঝপথে <script> লিখলে
         Alpine তখনো আসেনি, আর ফাংশনটা পাওয়া যেত না।

         বেশিরভাগ স্ক্রিনে এটা খালি থাকবে, আর সেটাই কাম্য: আচরণ যত বেশি
         কম্পোনেন্টে থাকে, স্ক্রিনে তত কম জাভাস্ক্রিপ্ট লাগে। --}}
    {{-- পাতার নিজের ফর্ম, যেগুলো **কোনো ফর্মের ভেতরে বসতে পারে না**।

         ── কেন এই স্ট্যাকটা লাগল ────────────────────────────────────────
         তালিকার পর্দাগুলো তাদের টুলবার একটা `<form method="GET">`-এর
         ভেতরে রাখে — ছাঁকনি ও খোঁজা তাতেই কাজ করে, আলাদা JavaScript
         ছাড়াই।

         কিন্তু HTML-এ ফর্মের ভেতরে ফর্ম বসে না। সংরক্ষিত দৃশ্যের মেনুতে
         POST ফর্ম বসানোর পর ব্রাউজার **গোটা মেনুটাকেই ফর্মের বাইরে সরিয়ে
         দিয়েছিল** — আর তাতে সে তার Alpine `x-data`-র বাইরে চলে গিয়ে
         `open` পেত না। ফল: মেনুটা DOM-এ আছে, মাপ ০×০, ক্লিক করলে কিছুই
         হয় না। আরেকটা মৃত বোতাম, এবার আমার নিজের বানানো।

         ২৭ অগাস্ট ২০২৬-এ ধরা পড়েছে ব্রাউজারে, PHPUnit-এ নয় — সাতটা
         টেস্ট সবুজ ছিল, কারণ ওরা HTTP-তে POST করে, DOM পার্স করে না।

         ── সমাধানটা মান-সম্মত, JavaScript নয় ────────────────────────────
         ফর্মগুলো এখানে বসে, গোটা পাতার শেষে, কোনো ফর্মের ভেতরে নয়। আর
         মেনুর বোতামগুলো `form="<id>"` দিয়ে তাদের ডাকে — HTML-এর নিজের
         নিয়ম, যেটা ঠিক এই কাজের জন্যই আছে। --}}
    @stack('detached-forms')

    {{-- ⭐ বার্তা — কল আসার পপআপ, ব্রাউজারের কলের পর্দা, "বার্তায় পাঠান"-এর পপআপ; কেবল তিন ABOS রূপে আর `messaging.use` চাবিতে
         (ওয়েব নমুনা M1UddRxK v7; [[MessengerChrome]])। ⛔ SAP ও Dynamic-এ কিছুই বসে না --}}
    @if (class_exists(\App\Modules\Messaging\Support\MessengerChrome::class) && \App\Modules\Messaging\Support\MessengerChrome::on())
        @include('messaging::partials.chrome')
    @endif

    {{-- ⭐ বের হওয়ার ৬০ সেকেন্ড আগের সতর্কতা — মিটার যেখানে চলে, কেবল সেখানে ([[x-shell.idle-warn]]) --}}
    @if ($abosIdleMinutes > 0)
        <x-shell.idle-warn />
    @endif

    @stack('scripts')
    {{-- ⭐ লোড হওয়ার পর্দা — পাতা বদলাতে দেরি হলে পুরো জীবন্ত লোগো (মালিক, ১ নভেম্বর ২০২৬: "loding eo Abos er full logo bosbe") --}}
    <div data-abos-loading class="abos-loading" aria-hidden="true"><x-brand.live-logo /></div>
</body>
</html>
@endif
