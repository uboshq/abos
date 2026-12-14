@props(['menu' => []])

{{--
    ⊞ সব মডিউল — বারের বোতাম আর তার নিচের ছোট পপআপ (৭ ডিসেম্বর ২০২৬; ফোনে পুরো পর্দা)।

    ── ⭐ কেন ফিরল, ২১ অক্টোবর ২০২৬ ─────────────────────────────────────
    মালিক: ⊞ লঞ্চার ফেরাও — Odoo, Google, M365, Fiori সবারই আছে। ওয়েবের মান ধাপ ২-এ (২০ অক্টোবর) বারটা Fiori-র মাপে নামানোর
    সময় এটা উঠে গিয়েছিল ("রেলেই সব মডিউল আছে")। ⓘ রেল আছে, কিন্তু রেল কেবল আইকন — নাম পড়তে হলে প্রতিটার উপর ইঁদুর রাখতে হয়,
    আর ফোনে রেলই নেই। এক নজরে সব মডিউল, নামসহ, খোঁজা দিয়ে — সেটাই এই পাতা।

    ── ⭐ পুরনোটাই, নতুন করে লেখা নয় ───────────────────────────────────
    বোতামটা এই ফাইলের আগের চার-বর্গের ⊞; পাতাটা Odoo রূপের শিটের ছাঁচে ([[shell.chrome.apps]]-এর `overlay`), একই
    `launcher` Alpine-উপাদান (shell.js) — কেবল খোঁজা এখন বাংলা আর ইংরেজি দুই নামেই, আর তীর-চাবি, Alt+M, সইয়ের সংখ্যা যোগ হলো।
    ⛔ আগের খসড়ার ঝুলন্ত প্যানেলটা (তিন কলাম, বোতামের নিচে) নয় — মালিক এবার পুরো পর্দা চেয়েছেন, পেছনটা হালকা ঝাপসা।

    ── ⭐ টাইল কোথা থেকে ─────────────────────────────────────────────────
    `$menu` — রেল যেটা আঁকে, ঠিক সেটাই ([[MenuBuilder::forUser()]]): অনুমতি নেই এমন সারি আর বন্ধ মডিউল ([[MenuSwitches]])
    সেখানেই বাদ। তাই রেলে যা আছে লঞ্চারেও তাই, একই ক্রমে। ⓘ যে মডিউলের একটাও খোলা পাতা নেই (সব সারি "শীঘ্রই") তার টাইল নেই —
    মরা টাইল রাখা হয় না; রেলে সে থাকে কেবল ঝুলন্ত তালিকা দেখাতে। টাইল চাপলে রেলের একই ঠিকানা: মডিউলের প্রথম পাতা, অর্থাৎ
    তার ড্যাশবোর্ড।

    ── ⭐ সইয়ের অপেক্ষা ──────────────────────────────────────────────────
    টাইলের কোণে ঐ মডিউলের কতগুলো কাগজ এই মানুষের সইয়ের অপেক্ষায় — অনুমোদনের ইনবক্সের হুবহু হিসাব
    ([[ApprovalEngine::pendingQueryFor()]]), মডিউল ধরে ভাগ করা। শূন্যে কিছুই নেই।

    ── ⓘ প্রিয় মডিউল টেনে সাজানো — নেই, ইচ্ছাকৃত ──────────────────────────
    মালিক চেয়েছিলেন "কেবল যদি ব্যবহারকারীর পছন্দের টেবিল আগে থেকেই থাকে"। নেই (users-এর `ui`/`theme`/`accent` ঘর আছে, ক্রমের
    কোনো ঘর নেই), আর নতুন মাইগ্রেশন নিষেধ — তাই এই ধাপে নয়।
--}}
@php
    $user = auth()->user();
    $registry = app(\App\Core\Module\ModuleRegistry::class);

    /* ⓘ সইয়ের অপেক্ষা, মডিউল ধরে — এক কোয়েরি (ইনবক্সের শর্তই, কেবল গোনা) */
    $waiting = [];
    if ($user !== null) {
        $waiting = app(\App\Core\Engines\Approval\ApprovalEngine::class)->pendingQueryFor($user)
            ->setEagerLoads([])
            ->reorder()
            ->toBase()
            ->select('approvals.module')
            ->selectRaw('count(*) as waiting')
            ->groupBy('approvals.module')
            ->pluck('waiting', 'module')
            ->map(fn ($n): int => (int) $n)
            ->all();
    }

    /* ⭐ রেলের একই ক্রম, এই মানুষের — উৎস একটাই ([[MenuBuilder::arranged()]]); আগে রেল সাজানো ছিল, লঞ্চার নয় (২৪ নভেম্বর ২০২৬) */
    $tiles = [];
    foreach (app(\App\Core\Services\MenuBuilder::class)->arranged($menu, $user) as $module) {
        $first = collect($module['groups'])->flatten(1)->firstWhere('url', '!==', null);

        if ($first === null) {
            continue;
        }

        /* ⓘ খোঁজার চাবি — বাংলা আর ইংরেজি দুই নামই, কোডসহ; ছোট হাতে (JS-এ একই রূপে মেলানো হয়) */
        $keys = [$module['code'], $module['label']];
        foreach ($module['codes'] as $code) {
            $definition = $registry->get($code);
            $keys[] = $code;
            $keys[] = $definition?->label('bn');
            $keys[] = $definition?->label('en');
        }

        $tiles[] = [
            'code' => $module['code'],
            'label' => $module['label'],
            'icon' => $module['icon'],
            'url' => $first['url'],
            'keys' => mb_strtolower(implode(' ', array_unique(array_filter($keys)))),
            'waiting' => array_sum(array_map(fn (string $code): int => $waiting[$code] ?? 0, $module['codes'])),
        ];
    }
@endphp

{{-- ⓘ `max-sm:contents` — ফোনে বোতাম লুকানো, আর বাক্সটাও কোনো ঘর নেয় না (নইলে বারে ১২px ফাঁকা থেকে যেত); পাতাটা `fixed`, তাই দেখায় --}}
<div x-data="launcher" class="relative shrink-0 max-md:contents" data-module-launcher-box
     @open-module-launcher.window="show()"
     @keydown.window="hotkey($event)"
     @resize.window="place()">
    {{-- ⓘ ফোনে (sm-এর নিচে) বোতামটা বারে নয়, নিচের নেভিগেশনের "আরও"-তে ([[shell.bottom-nav]]) — পাতাটা একই, এখান থেকেই খোলে।
         ⛔ ৩৭৫px-এ বারে জায়গা ~১০৭px: ⊞ ৪০ + লোগো ৪১ + খোঁজার আইকন ৪৪ ধরে না, আর খোঁজার আইকনটা লোগোর উপর চেপে বসত
         (ছবিতে মাপা, ২১ অক্টোবর ২০২৬)। ফোনের "রেল" নিচের বারটাই, তাই ⊞-ও সেখানে। --}}
    <button type="button" x-ref="button"
            data-module-launcher
            @click="show()"
            :aria-expanded="openFlag"
            aria-haspopup="dialog"
            aria-controls="module-launcher"
            aria-keyshortcuts="Alt+M"
            class="grid size-[48px] shrink-0 place-items-center rounded-full text-(--color-topbar-ink-muted) max-md:hidden
                   transition-colors hover:bg-(--color-topbar-hover) hover:text-(--color-topbar-ink)
                   focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)"
            style="--topbar-control-h: 48px"
            aria-label="{{ __('core.ui.all_modules') }}"
            title="{{ __('core.ui.all_modules') }} (Alt+M)">
        {{-- চারটা বর্গ — ⊞। ⓘ ৯ ফোঁটা Odoo-র চিহ্ন; এটা ABOS-এর নিজের, তাই আলাদা দেখতে হওয়াই ঠিক। --}}
        {{-- ⭐ Managio-তে চার বর্গের বদলে Managio-র চার গোল বিন্দু (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
        @if (config('abos.login_brand') === 'managio'
             && in_array(\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)), ['blue', 'rose', 'navy'], true))
            {{-- ⭐ Managio · Univer: Microsoft-এর মতো ৩×৩ বর্গ, ভরা সাদা — টিল বারে সবচেয়ে স্পষ্ট (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
            <svg data-univer-waffle viewBox="0 0 18 18" width="24" height="24" fill="currentColor" style="color: #ffffff" aria-hidden="true">
                @foreach ([1, 7.5, 14] as $y)
                    @foreach ([1, 7.5, 14] as $x)
                        <rect x="{{ $x }}" y="{{ $y }}" width="3" height="3" rx=".4"/>
                    @endforeach
                @endforeach
            </svg>
        @elseif (config('abos.login_brand') === 'managio')
            <img src="{{ asset('brand/managio/favicon.svg') }}?v=final-13dec" alt="" aria-hidden="true" class="block size-[35px]">
        @else
        <span class="grid grid-cols-2 gap-[5px]" aria-hidden="true">
            @foreach ([1, 2, 3, 4] as $square)
                <span class="block size-[15px] rounded-[4px]" style="background: var(--color-launcher-{{ $square }})"></span>
            @endforeach
        </span>
        @endif
    </button>

    {{--
        ⭐ বোতামের ঠিক নিচে ছোট পপআপ — মালিক, ৭ ডিসেম্বর ২০২৬: "পুরো পর্দা জুড়ে তো এটা খুলতে পারবে না … একটা ছোট্ট করে পপআপ আসবে …
        টপ বারে আইকনটা থেকে আইকনটার নিচে বরাবর … মডিউলের আইকনগুলো শুধুমাত্র আঁকা আইকনগুলো থাকবে, এটার ব্যাকগ্রাউন্ডে কোনো কিছু থাকবে না"।

        ⓘ বাইরের স্তরটা পুরো পর্দার স্বচ্ছ ঘর — কেবল বাইরে চাপলে বন্ধ করতে; কার্ডটা বোতামের নিচে, তার জায়গা JS মাপে (`panelStyle`,
          পর্দার কিনারা ছাড়িয়ে যায় না)। ⓘ ফোনে আর ছোট ট্যাবলেটে (৭৬৮px-এর নিচে) বোতামটা বারে নেই — নিচের "আরও" থেকে খোলে — তাই সেখানে আগের মতো পুরো পর্দা।
        ⓘ টাইল: কেবল আঁকা আইকন, মডিউলের নিজের রঙে (`--color-launcher-<কোড>`, সাদা পটে সবগুলো ৪:১-এর উপরে মাপা, tokens.css); পেছনে কোনো পট নেই।
        ⓘ ARIA: dialog, ভেতরে grid — তীর-চাবি চোখের সারি ধরেই চলে (`move()`)।
    --}}
    <div id="module-launcher" x-show="open" x-cloak
         data-module-launcher-sheet
         role="dialog" aria-modal="true" aria-label="{{ __('core.ui.all_modules') }}"
         @click.self="close()"
         class="pops-onto-page fixed inset-0 z-50 overflow-y-auto bg-(--color-launcher-scrim) backdrop-blur-sm
                md:overflow-visible md:bg-transparent md:backdrop-blur-none">
        <div data-launcher-panel :style="panelStyle"
             class="mx-auto w-full px-4 pt-6 pb-[calc(var(--spacing-bottom-nav)+2rem)]
                    md:fixed md:m-0 md:flex md:max-h-[min(560px,calc(100dvh-96px))] md:w-[400px] md:flex-col md:rounded-[16px] md:border
                    md:border-(--color-border) md:bg-(--color-surface-card) md:p-3 md:shadow-(--shadow-overlay)">
            <div class="flex items-center gap-2 md:shrink-0">
                <label class="flex min-h-[44px] min-w-0 flex-1 items-center gap-2 rounded-full border border-(--color-border)
                              bg-(--color-surface-card) px-4 text-(--color-ink-muted)
                              focus-within:border-(--color-brand-500) md:min-h-[40px] md:px-3">
                    <svg viewBox="0 0 24 24" class="size-[18px] shrink-0 fill-current" aria-hidden="true">
                        <path d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2Zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12Z"/>
                    </svg>
                    <input type="search" x-ref="q" x-model="q" data-launcher-search
                           autocomplete="off" enterkeyhint="go"
                           @keydown.down.prevent="first()"
                           @keydown.enter.prevent="openFirst()"
                           aria-label="{{ __('core.ui.all_modules_search') }}"
                           aria-controls="module-launcher-grid"
                           placeholder="{{ __('core.ui.all_modules_search') }}"
                           class="min-w-0 flex-1 border-0 bg-transparent text-sm text-(--color-ink) outline-none
                                  placeholder:text-(--color-ink-placeholder)">
                </label>

                {{-- ⓘ ফোনে বন্ধ করার বোতাম; বড় পর্দায় বাইরে চাপা বা Esc --}}
                <button type="button" @click="close()"
                        class="grid size-[44px] shrink-0 place-items-center rounded-full text-(--color-ink-muted) md:hidden
                               hover:bg-(--color-surface-hover)
                               focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)"
                        aria-label="{{ __('core.action.close') }} (Esc)">
                    <svg viewBox="0 0 24 24" class="size-[20px] fill-current" aria-hidden="true">
                        <path d="m12 10.6 5.3-5.3 1.4 1.4-5.3 5.3 5.3 5.3-1.4 1.4-5.3-5.3-5.3 5.3-1.4-1.4 5.3-5.3-5.3-5.3 1.4-1.4z"/>
                    </svg>
                </button>
            </div>

            <div id="module-launcher-grid" role="grid" aria-label="{{ __('core.ui.all_modules') }}"
                 class="mt-6 md:mt-2 md:min-h-0 md:overflow-y-auto md:overscroll-contain"
                 @keydown="move($event)">
                <div role="row" data-launcher-row class="grid grid-cols-3 gap-1">
                    @foreach ($tiles as $tile)
                        <div role="gridcell" data-launcher-cell data-launcher-keys="{{ $tile['keys'] }}">
                            <a href="{{ $tile['url'] }}" data-launcher-tile="{{ $tile['code'] }}"
                               class="flex flex-col items-center gap-1.5 rounded-[12px] px-1 pt-3 pb-2.5 text-center
                                      transition-colors hover:bg-(--color-surface-hover)
                                      focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)"
                               @if ($tile['waiting'] > 0)
                                   aria-label="{{ $tile['label'] }} — {{ __('core.ui.waiting_signature', ['count' => $tile['waiting']]) }}"
                               @endif>
                                {{-- ⭐ কেবল আঁকা আইকন, মডিউলের রঙে — পেছনে কোনো বাক্স নেই (মালিক, ৭ ডিসেম্বর ২০২৬) --}}
                                <span data-launcher-icon class="relative grid size-[36px] shrink-0 place-items-center"
                                      style="color: var(--color-launcher-{{ $tile['code'] }})"
                                      aria-hidden="true">
                                    <x-ui.icon :name="$tile['icon']" :size="30" drawn />
                                    @if ($tile['waiting'] > 0)
                                        <span data-launcher-waiting="{{ $tile['waiting'] }}"
                                              title="{{ __('core.ui.waiting_signature', ['count' => $tile['waiting']]) }}"
                                              class="absolute -end-[10px] -top-[6px] flex min-w-[20px] items-center justify-center rounded-full
                                                     border-2 border-(--color-surface-card) bg-(--color-danger) px-[5px] text-[11px]
                                                     font-semibold leading-[16px] text-white">{{ $tile['waiting'] > 99 ? '99+' : $tile['waiting'] }}</span>
                                    @endif
                                </span>
                                <span class="w-full text-[13px] leading-snug font-medium [overflow-wrap:anywhere]
                                             text-(--color-ink)">{{ $tile['label'] }}</span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>

            <p x-show="none" x-cloak data-launcher-none class="mt-6 text-center text-sm text-(--color-ink-muted) md:my-4">
                {{ __('core.ui.all_modules_none') }}
            </p>
        </div>
    </div>
</div>
