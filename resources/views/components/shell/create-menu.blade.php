{{--
    ＋ তৈরি করুন — যা যা এখান থেকে শুরু করা যায়।

    ডান দিকের ঝাঁকের প্রথম জিনিস, কারণ এটাই একমাত্র যেটা কাজ *শুরু* করে;
    বাকিগুলো জানায় বা পর্দা বদলায়।

    <b>তালিকাটা এখানে, স্ক্রিনে নয়।</b> নতুন কিছু তৈরি করার পথ যোগ করতে হলে
    নিচের সারিতে এক লাইন — মডিউল যেদিন আসে সেদিন তার এন্ট্রিও আসে। এতে দুটো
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
    /**
     * ['route' => রুটের নাম, 'label' => অনুবাদের চাবি, 'icon' => [[x-ui.icon]]-এর নাম, 'can' => অনুমতি|null]
     *
     * মডিউল এলে এখানেই এক সারি — Sales এলে বিক্রয় চালান, Purchase এলে ক্রয়
     * আদেশ, Accounts এলে ভাউচার।
     */
    $entries = collect([
        /*
         * ক্রমটা কাজের দিনের, বর্ণমালার নয় — কাউন্টারের বিক্রয় সবার
         * উপরে কারণ ওটাই সবচেয়ে বেশিবার চাপা হয়, আর মাস্টার ডেটা
         * (গ্রাহক · সরবরাহকারী · পণ্য) নিচে কারণ ওগুলো রোজ তৈরি হয় না।
         *
         * ⚠️ `can`-এর নামগুলো অনুমান নয়, module.php থেকে মিলিয়ে নেওয়া।
         * ভুল নাম লিখলে `can()` চিরকাল false ফেরত দেয় — সারিটা কারো
         * কাছেই দেখা যেত না, আর কোনো ত্রুটিও আসত না।
         *
         * ⭐ সরাসরি বিক্রয়ের অনুমতি `sales.challan.create`, নিজের নামে
         * নয় — কারণ ওটা এক চাপে চালান ও বিল দুইটাই বানায়, আর মেনুর
         * সারিটাও ঠিক এই অনুমতিই চায়।
         */
        /*
         * ⭐ মালিক, ১ অক্টোবর ২০২৬: *"তৈরি করুন বোতামে থাকবে — সরাসরি বিক্রয়, সরাসরি ক্রয়,
         * ভাউচার (সব), গ্রাহক, সরবরাহকারী, পণ্য"*। ⓘ অর্ডার এখান থেকে সরেছে; অর্ডার তার
         * নিজের মেনুতে। ভাউচারের পাঁচ ধরনই আলাদা সারিতে — রুটে `{type}` লাগে।
         * ⭐ সরাসরি বিক্রয়ের অনুমতি `sales.challan.create` (চালান+বিল এক চাপে); সরাসরি
         * ক্রয়ের `purchase.bill.create` — মেনুর সারি দুটো ঠিক এই চাবিই চায়।
         */
        ['route' => 'sales.direct.create', 'label' => 'core.create.direct_sale', 'group' => 'sales', 'icon' => 'sales', 'can' => 'sales.challan.create', 'setting' => 'sales.screen_direct'],
        // ⭐ টাকা জমার খবর — ওয়েবের শর্টকাট (মালিক, ১৬ নভেম্বর ২০২৬); এসআর থেকে হেড অফ সেলস, যার চাবি আছে
        ['route' => 'sales.claim.request.create', 'label' => 'sales::menu.deposit_report', 'group' => 'sales', 'icon' => 'wallet', 'can' => 'sales.claim.submit'],
        ['route' => 'purchase.direct.create', 'label' => 'purchase::menu.direct', 'group' => 'purchase', 'icon' => 'purchase', 'can' => 'purchase.bill.create', 'setting' => 'purchase.screen_direct'],
        ['route' => 'accounts.voucher.create', 'params' => ['type' => 'receipt'], 'label' => 'accounts::approval.receipt', 'group' => 'accounts', 'icon' => 'inbox', 'can' => 'accounts.voucher.create'],
        ['route' => 'accounts.voucher.create', 'params' => ['type' => 'payment'], 'label' => 'accounts::approval.payment', 'group' => 'accounts', 'icon' => 'outbox', 'can' => 'accounts.voucher.create'],
        ['route' => 'accounts.voucher.create', 'params' => ['type' => 'expense'], 'label' => 'accounts::approval.expense', 'group' => 'accounts', 'icon' => 'wallet', 'can' => 'accounts.voucher.create'],
        ['route' => 'accounts.voucher.create', 'params' => ['type' => 'journal'], 'label' => 'accounts::approval.journal', 'group' => 'accounts', 'icon' => 'book', 'can' => 'accounts.voucher.create'],
        ['route' => 'accounts.voucher.create', 'params' => ['type' => 'contra'], 'label' => 'accounts::approval.contra', 'group' => 'accounts', 'icon' => 'swap', 'can' => 'accounts.voucher.create'],
        // ⭐ ডেবিট আর ক্রেডিট নোট — মালিক, ৩ অক্টোবর ২০২৬; নোট বানানোর চাবি `accounts.note.manage`
        ['route' => 'accounts.note.dn.create', 'label' => 'accounts::note.debit_note', 'group' => 'accounts', 'icon' => 'arrow_up', 'can' => 'accounts.note.manage'],
        ['route' => 'accounts.note.cn.create', 'label' => 'accounts::note.credit_note', 'group' => 'accounts', 'icon' => 'arrow_down', 'can' => 'accounts.note.manage'],
        // ⭐ দিন শেষের হিসাব — দিন বন্ধের শর্টকাট, কেবল যাঁর দিন বন্ধের চাবি আছে (মালিক, ১৮ নভেম্বর ২০২৬: '+' মেনুর নিচে)
        ['route' => 'executive.dayclose', 'label' => 'accounts::dayclose.create_menu', 'group' => 'accounts', 'icon' => 'check-circle', 'can' => 'accounts.day_close.close'],
        ['route' => 'customer.create', 'label' => 'core.create.customer', 'group' => 'sales', 'icon' => 'customer', 'can' => 'customer.create'],
        ['route' => 'supplier.create', 'label' => 'core.create.supplier', 'group' => 'purchase', 'icon' => 'supplier', 'can' => 'supplier.create'],
        ['route' => 'inventory.product.create', 'label' => 'core.create.product', 'group' => 'inventory', 'icon' => 'inventory', 'can' => 'inventory.product.create'],
    ])
      /*
       * ⭐ Managio — ＋-এ সবার আগে POS, আর ক্রয়ে সবার আগে POS ক্রয় (মালিক, ১৫ ডিসেম্বর ২০২৬:
       *   "Top bare + botame fast POS dibe … Purches e pos purches dibe fast e")।
       */
      ->when(config('abos.edition') === 'managio', fn ($c) => $c->prepend(
          ['route' => 'pos.purchase', 'label' => 'pos::menu.purchase_counter', 'group' => 'purchase', 'icon' => 'purchase', 'can' => 'pos.purchase'],
      )->prepend(
          ['route' => 'sales.pos.index', 'label' => 'pos::menu.pos', 'group' => 'sales', 'icon' => 'cash', 'can' => 'sales.pos'],
      ))
      ->filter(fn ($e) => ! ($e['can'] ?? null) || auth()->user()?->can($e['can']))
      // ⭐ মেনুর সুইচে বন্ধ পর্দা "+ নতুন"-এও নেই (মালিক, ১৮ ডিসেম্বর ২০২৬: MRG-তে সরাসরি ক্রয় কেন)
      ->filter(fn ($e) => ! ($e['setting'] ?? null) || (bool) app(\App\Core\Services\SettingsService::class)->get($e['setting'], true))

      /*
       * ⚠️ ঠিকানাটা এখানেই বানানো হয়, আর **বানাতে না পারলে সারিটা বাদ**।
       *
       * আগে কেবল `Route::has()` দেখা হত। ওটা যথেষ্ট নয় — নামটা থাকলেই
       * `route()` চলে না: ভাউচারের রুটে একটা `{type}` লাগে, আর প্যারামিটার
       * ছাড়া ডাকলে `route()` **ব্যতিক্রম ছোঁড়ে**। ⓘ ফল হত ভয়াবহ: শেল
       * আঁকা হয় **প্রতিটা পাতায়**, তাই একটা সারির ভুলে **গোটা অ্যাপ ৫০০**।
       *
       * ⭐ ধরা পড়েছে `ComponentTest`-এ, লেখার দিনেই — নাহলে এটা লাইভে যেত।
       * তাই যাচাইটা এখন কাঠামোগত: `Route::has()` নয়, **সত্যিকারের
       * ঠিকানা বানিয়ে দেখা**। নতুন সারি প্যারামিটার চাইলে সে চুপচাপ
       * বাদ পড়বে, অ্যাপ মরবে না।
       */
      ->map(function ($e) {
          try {
              $e['href'] = route($e['route'], $e['params'] ?? []);
          } catch (\Throwable) {
              return null;
          }

          return $e;
      })
      ->filter()
      /* ⭐ দলে দলে — বিক্রয় · ক্রয় · মজুদ · হিসাব, মাথায় দলের নাম (মালিক, ২৬ অক্টোবর ২০২৬: "ei rokom group kore dio" — নমুনার ক্রম) */
      ->sortBy(fn ($e) => array_search($e['group'], ['sales', 'purchase', 'inventory', 'accounts'], true), SORT_REGULAR)
      ->groupBy('group');
@endphp

{{-- ⓘ ফোনের নিচের বারের ＋ এই তালিকাই খোলে (`open-create-menu`, [[shell.bottom-nav]]) — পরের টিকে, নইলে একই চাপ বোতামের
     `click.outside`-এ পৌঁছে সাথে সাথে বন্ধ করে দিত --}}
<div x-data="createMenu" class="relative" data-shell-create @open-create-menu.window="openSoon()">
    {{-- ⭐ শুধু ＋ চিহ্ন, "তৈরি করুন" লেখা নেই — মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "তৈরি করুন লিখতে হবে না, প্লাস চিহ্ন দেয়া থাকতে হবে"।
         ⓘ নামটা পর্দা-পাঠক আর হাতের কার্সারে থাকে (`aria-label`, `title`)। --}}
    <button type="button"
            @click="open = ! open" @click.outside="open = false" aria-label="{{ __('core.action.create') }}" title="{{ __('core.action.create') }}"
            @keydown.escape.window="open = false"
            :aria-expanded="open.toString()"
            class="grid size-(--spacing-touch) place-items-center rounded-(--radius-field)
                   bg-(--color-brand-500) text-white
                   transition-colors hover:brightness-110">
        <svg viewBox="0 0 24 24" aria-hidden="true" class="size-6 shrink-0 fill-current">
            <path d="M11 5h2v6h6v2h-6v6h-2v-6H5v-2h6V5Z"/>
        </svg>
        {{-- ⚠️ শেষের লুকানো তীরটা রাখা — কয়েকটা রূপ "শেষ svg" লুকায় (navy-look `svg:last-child`); তীর না থাকলে ＋ নিজেই শেষ হয়ে লুকিয়ে যেত --}}
        <svg viewBox="0 0 24 24" aria-hidden="true" class="hidden"><path d="M7 10l5 5 5-5H7Z"/></svg>
    </button>

    <div x-show="open" x-cloak x-transition.opacity
         class="pops-onto-page absolute end-0 z-30 mt-1 w-56 overflow-hidden rounded-(--radius-card)
                border border-(--color-border) bg-(--color-surface-card) shadow-lg">
        @forelse ($entries as $group => $rows)
            <p class="px-3 pt-2 pb-1 text-2xs font-semibold uppercase tracking-wide text-(--color-ink-muted)" data-create-group="{{ $group }}">{{ __('core.create.group.'.$group) }}</p>
            @foreach ($rows as $entry)
                {{-- ⭐ প্রতিটা সারির বাঁয়ে আঁকা আইকন — চোখ নাম পড়ার আগেই কাজটা চেনে (মালিক, ২৬ অক্টোবর ২০২৬: "ei gulor pase icon bosaw") --}}
                <a href="{{ $entry['href'] }}"
                   class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-(--color-surface-hover)">
                    <span class="shrink-0 text-(--color-ink-muted)"><x-ui.icon :name="$entry['icon']" :size="16" :drawn="true" /></span>
                    <span>{{ __($entry['label']) }}</span>
                </a>
            @endforeach
        @empty
            <p class="px-3 py-3 text-sm text-(--color-ink-muted)">
                {{ __('core.create.nothing_yet') }}
            </p>
        @endforelse
    </div>
</div>
