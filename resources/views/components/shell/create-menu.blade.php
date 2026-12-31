{{--
    ＋ তৈরি করুন — যা যা এখান থেকে শুরু করা যায়।

    ডান দিকের ঝাঁকের প্রথম জিনিস, কারণ এটাই একমাত্র যেটা কাজ *শুরু* করে;
    বাকিগুলো জানায় বা পর্দা বদলায়।

    <b>তালিকাটা config/create_menu.php-এ, স্ক্রিনে নয় (20 Dec 2026 থেকে).</b> নতুন কিছু তৈরি করার পথ যোগ করতে হলে
    সেখানে এক সারি — মডিউল যেদিন আসে সেদিন তার এন্ট্রিও আসে। এতে দুটো
    জিনিস ঠিক থাকে: ক্রমটা সব পর্দায় এক, আর কোনো মডিউল "আমারটা এখানে
    বসাতে ভুলে গেছি" অবস্থায় থাকে না।

    <b>যে রুটের ঠিকানা বানানো যায় না, তার সারিও নেই।</b> প্রতিটা সারির href
    নিচেই তৈরি হয়, আর তৈরি করতে না পারলে সারিটা বাদ যায়। তাই আধা-তৈরি
    মডিউলের এন্ট্রি মেনুতে এসে ৪০৪-এ নিয়ে যায় না। মেনুর মৃত সারি এই
    প্রকল্পে দুবার সরানো হয়েছে; তৃতীয়বার যেন না লাগে।

    <b>তালিকাটা ভরল ৪ সেপ্টেম্বর ২০২৬।</b> এখানে আগে লেখা ছিল "ABOS-এ কোনো
    লেনদেনের মডিউল নেই, তাই তালিকাটা খালি" — লেখার দিন সেটা সত্যি ছিল। কিন্তু
    বিক্রয়, ক্রয়, হিসাব ও মজুদ বসে যাওয়ার পরেও সারিগুলো মন্তব্যের ভেতরেই থেকে
    গিয়েছিল, আর ＋ বোতাম চাপলে রোজ লেখা উঠত <i>"এখনো তৈরি করার কিছু নেই"</i> —
    অথচ ঠিক তখনই ওই মডিউলগুলো দিয়েই সারাদিন কাজ হচ্ছিল।

    <b>খালি অবস্থার বার্তাটা রয়ে গেল, আর ওটা এখনো দরকার</b> — যে ক্রেতা কেবল
    হিসাব কিনবেন, তাঁর কাছে বিক্রয়ের সারিগুলো থাকবে না। "কিছু নেই" জানা আর
    "কাজ করল না" ভাবা এক নয়।
--}}
@php
    /*
     * ⭐ কোন সারি আসবে, তা এখন এক জায়গায় — config/create_menu.php ([[\App\Core\Support\CreateMenu]]); মালিকের আদেশ, MRG লাইভ,
     *   20 Dec 2026: দোকানে কেবল দোকানের দরকারি, ডিপোতে ডিপোর। ধরন = ব্যবসার ধরন, না থাকলে এডিশন (Managio দোকান, ABOS ডিপো)।
     * ⓘ অনুমতি, মডিউলের সুইচ, মেনুর সেটিং আর ঠিকানা বানানো যায় কি না - আগের সব ছাঁকনি ওই ক্লাসে; মেনু থেকে সরালে রুট বন্ধ হয় না।
     */
    $entries = app(\App\Core\Support\CreateMenu::class)->groups(auth()->user());
@endphp

{{-- ⓘ ফোনের নিচের বারের ＋ এই তালিকাই খোলে (`open-create-menu`, [[shell.bottom-nav]]) — পরের টিকে, নইলে একই চাপ বোতামের
     `click.outside`-এ পৌঁছে সাথে সাথে বন্ধ করে দিত --}}
<div x-data="createMenu" data-create-url="{{ route('search', ['create' => 1, 'here' => strstr((string) request()->route()?->getName(), '.', true) ?: '']) }}" class="relative" data-shell-create @open-create-menu.window="openSoon()">
    {{-- ⭐ শুধু ＋ চিহ্ন, "তৈরি করুন" লেখা নেই — মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "তৈরি করুন লিখতে হবে না, প্লাস চিহ্ন দেয়া থাকতে হবে"।
         ⓘ নামটা পর্দা-পাঠক আর হাতের কার্সারে থাকে (`aria-label`, `title`)। --}}
    <button type="button"
            @click="toggle()" aria-label="{{ __('core.action.create') }}" title="{{ __('core.action.create') }}"
            @keydown.escape.window="open = false"
            :aria-expanded="open.toString()"
            class="grid size-(--spacing-touch) place-items-center rounded-(--radius-field)
                   bg-(--color-brand-500) text-white
                   transition-colors hover:brightness-110">
        <x-ui.icon name="plus_fill" class="size-6 shrink-0" />
        {{-- ⚠️ শেষের লুকানো তীরটা রাখা — কয়েকটা রূপ "শেষ svg" লুকায় (navy-look `svg:last-child`); তীর না থাকলে ＋ নিজেই শেষ হয়ে লুকিয়ে যেত --}}
        <x-ui.icon name="caret_fill" class="hidden" />
    </button>

    {{-- ⓘ বাইরে চাপলে বন্ধ — বোতাম নয়, পুরো প্যানেল ধরে; নইলে খোঁজার ঘরে চাপলেই তালিকা বন্ধ হত --}}
    <div x-show="open" x-cloak x-transition.opacity @click.outside="closeOutside($event)"
         class="pops-onto-page absolute end-0 z-30 mt-1 max-h-96 w-72 overflow-y-auto rounded-(--radius-card)
                border border-(--color-border) bg-(--color-surface-card) shadow-lg">
        <div class="sticky top-0 z-10 border-b border-(--color-border) bg-(--color-surface-card) p-2">
            <input type="search" x-model="q" x-ref="find" autocomplete="off" data-create-find
                   placeholder="{{ __('core.create.find') }}" aria-label="{{ __('core.create.find') }}"
                   class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">
        </div>
        @forelse ($entries as $group => $rows)
            <p class="px-3 pt-2 pb-1 text-2xs font-semibold uppercase tracking-wide text-(--color-ink-muted)" data-create-group="{{ $group }}" x-show="q === ''">{{ __('core.create.group.'.$group) }}</p>
            @foreach ($rows as $entry)
                {{-- ⭐ প্রতিটা সারির বাঁয়ে আঁকা আইকন — চোখ নাম পড়ার আগেই কাজটা চেনে (মালিক, ২৬ অক্টোবর ২০২৬: "ei gulor pase icon bosaw") --}}
                <a href="{{ $entry['href'] }}" data-create-name="{{ __($entry['label']) }}" x-show="shows($el.dataset.createName)"
                   class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-(--color-surface-hover)">
                    <span class="shrink-0 text-(--color-ink-muted)"><x-ui.icon :name="$entry['icon']" :size="16" :drawn="true" /></span>
                    <span>{{ __($entry['label']) }}</span>
                </a>
            @endforeach
        @empty
            <p class="px-3 py-3 text-sm text-(--color-ink-muted)" x-show="modules.length === 0">
                {{ __('core.create.nothing_yet') }}
            </p>
        @endforelse

        {{-- ⭐ বাকি সব তৈরির পাতা, যে মডিউলে আছেন সেটা আগে — চাপলে আসে ([[EveryCreate]]; মালিক, ৩১ ডিসেম্বর ২০২৬) --}}
        <p class="border-t border-(--color-border) px-3 pt-3 pb-1 text-xs font-semibold text-(--color-ink)" x-show="modules.length > 0 && q === ''">{{ __('core.create.everything') }}</p>
        <template x-for="module in modules" :key="module.code">
            <div data-create-module x-show="moduleShows(module)">
                <p class="px-3 pt-2 pb-1 text-2xs font-semibold uppercase tracking-wide text-(--color-ink-muted)" x-text="module.label"></p>
                <template x-for="row in module.rows" :key="row.url">
                    <a :href="row.url" x-show="shows(row.label)" x-text="row.label" class="block px-3 py-2 text-sm hover:bg-(--color-surface-hover)"></a>
                </template>
            </div>
        </template>
        <p class="px-3 py-3 text-sm text-(--color-ink-muted)" x-show="failed">{{ __('core.create.not_loaded') }}</p>
        <p class="px-3 py-3 text-sm text-(--color-ink-muted)" x-show="nothingFound">{{ __('core.create.none_found') }}</p>
    </div>
</div>
