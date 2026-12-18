{{-- ⓘ রেলের মাথা — ⊞ সব মডিউল আর ABOS চিহ্ন (= হোম); [[shell.sidebar]] থেকে হুবহু আলাদা করা, কারণ ফাইলটা ১,০০০ লাইন ছাড়িয়েছিল ([[NoScreenGrowsPastAThousandLinesTest]], ৮ ডিসেম্বর ২০২৬)।
     ⓘ চলক সব মূল পাতার: $railLauncher, $underBar, $onDashboard। --}}
@if ($railLauncher)
    {{-- ⭐ ⊞ সব মডিউল রেলের মাথায়, A-র উপরে; চাপলে তালিকা ঠিক ডান পাশে খোলে (মালিক, ৭ ডিসেম্বর ২০২৬; [[RailLauncher]])।
         ⓘ তালিকাটা একটাই — উপরের বারের [[shell.launcher]]; এই বোতাম কেবল ডাকে (`open-module-launcher`), আর জায়গাটা
         JS এই বোতাম ধরেই মাপে (`place()`)। Alt+M, খোঁজা, তীর-চাবি — সব আগের মতোই। --}}
    <button type="button" data-rail-launcher
            @click="$dispatch('open-module-launcher')"
            aria-haspopup="dialog" aria-controls="module-launcher" aria-expanded="false"
            aria-keyshortcuts="Alt+M"
            aria-label="{{ __('core.ui.all_modules') }}"
            title="{{ __('core.ui.all_modules') }} (Alt+M)"
            class="relative flex h-10 w-full shrink-0 items-center justify-center
                   focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)">
        <span data-rail-launcher-tile class="grid size-10 place-items-center rounded-[10px]" aria-hidden="true">
            @if (config('abos.login_brand') !== 'managio')
            <span class="grid grid-cols-2 gap-[3px]">
                @foreach ([1, 2, 3, 4] as $square)
                    <span class="block size-[11px] rounded-[3px]" style="background: var(--color-launcher-{{ $square }})"></span>
                @endforeach
            </span>
            @else
            {{-- ⓘ কেবল Managio-তে (মালিক, ১৪ ডিসেম্বর ২০২৬: "এই পরিবর্তনগুলো শুধুমাত্র ম্যানেজিওর জন্যই") --}}
            {{-- ⭐ ABOS রূপে ৩×৩ নয় ফোঁটা — "সব মডিউল"-এর আন্তর্জাতিক চেনা চিহ্ন (Google/Microsoft 365), রেলের লেখার রঙে,
                 অন্ধকারেও দেখা যায় (মালিক, ১৪ ডিসেম্বর ২০২৬: "৩ লাইনে ৯টা ফোঁটা … এন্টারপ্রাইজ গ্রেডের একটা মডিউল আইকন") --}}
            {{-- ⓘ Microsoft 365-এর অ্যাপ-চালকের মতো ৩×৩ ছোট বর্গ, মাঝে স্পষ্ট ফাঁক (মালিক, ১৪ ডিসেম্বর ২০২৬: "মাইক্রোসফটের সেম আইকনটা") — SVG, তাই মাপ ভাঙে না --}}
            <svg data-rail-launcher-dots viewBox="0 0 18 18" width="20" height="20" fill="currentColor" class="text-(--color-ink)" aria-hidden="true">
                @foreach ([1, 7.5, 14] as $y)
                    @foreach ([1, 7.5, 14] as $x)
                        <rect x="{{ $x }}" y="{{ $y }}" width="3" height="3" rx=".4"/>
                    @endforeach
                @endforeach
            </svg>
            @endif
        </span>
    </button>
@endif

@if ($ubosRail ?? false)
    {{-- ⓘ UBOS রূপ: হোম-টাইল নেই — বারের কোম্পানি-লোগোই হোম (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
@elseif ($underBar)
    {{-- ⭐ রেলের মাথায় ABOS-এর চিহ্ন — সেটাই হোমের বোতাম (মালিক, ২১ অক্টোবর ২০২৬: *"customer brand in the bar,
         ABOS logo on the rail"*)। বারের বাঁ কোণে এখন গ্রাহকের নিজের লোগো ([[shell.topbar]]), আর পণ্যের চিহ্ন এখানে।
         ⛔ আগে এখানে মালিকের নমুনার ⌂ ঘর ছিল — চিহ্নটা তার জায়গা নিল, পাশে আলাদা ⌂ আর নেই: একই গন্তব্যে দুইটা
         ঘর মানে প্রতিবার "কোনটা চাপব" ভাবা (এই ফাইলের ৩ সেপ্টেম্বরের নিয়ম)।
         ⓘ মডিউলের টাইলের একই মাপ ও একই "এখানে আছি" দাগ; চিহ্নটা সাদা পাতে (`--color-logo-plate`), কারণ সে সাদা
         জমিনের জন্য আঁকা — নেভি রেলে বা অন্ধকারে সরাসরি বসালে টিলটা মিলিয়ে যেত। --}}
    <a href="{{ route('dashboard') }}" data-rail-home
       class="relative flex h-8 w-full items-center justify-center
              focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-gold)"
       @if ($onDashboard) aria-current="page" @endif
       aria-label="{{ config('abos.login_brand') === 'managio' ? 'Managio' : 'ABOS' }} · {{ __('core.a11y.home') }}"
       title="{{ __('core.a11y.home') }}">
        <span class="grid size-8 place-items-center bg-(--color-logo-plate)" aria-hidden="true"
              style="border-radius: var(--rail-tile-radius);
                     @if ($onDashboard) box-shadow: inset var(--rail-tile-on-edge-w) 0 0 var(--rail-tile-on-edge); @endif">
            {{-- ⭐ জীবন্ত চিহ্ন — উপরের বারের লোগোর একই A আর সোনালি বল (মালিক, ১৩ নভেম্বর ২০২৬) --}}
            <x-brand.live-logo icon-only data-rail-abos class="h-[22px] w-auto" />
        </span>
    </a>
@else
<a href="{{ route('dashboard') }}"
   @class([
       'mb-1 grid size-10 shrink-0 place-items-center overflow-hidden rounded-[11px]',
       'bg-white transition-all',
       'shadow-lg' => $onDashboard,
       'hover:-translate-y-px hover:shadow-md' => ! $onDashboard,
   ])
   @if ($onDashboard) aria-current="page" @endif
   title="{{ __('core.menu.dashboard') }}">
    {{-- `alt` খালি নয় — এই লিংকটার নাম `title` থেকে আসে,
         আর চিহ্নটা তার সাজ। দুইটাতেই নাম দিলে পর্দা-পাঠক
         একই কথা দুবার বলত। --}}
    <x-brand.live-logo icon-only aria-hidden="true" class="h-7 w-auto" />
</a>
@endif
