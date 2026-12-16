@props([
    'company',
    'branch' => null,
    /**
     * ⭐ বারে, কোম্পানির নিজের লোগোর পাশে (মালিক, ২১ অক্টোবর ২০২৬; [[shell.topbar]]-এর `data-shell-logo`):
     *  · বোতামে লোগো নেই — লোগোটা বাঁয়ের চিহ্নেই, একই লোগো পাশাপাশি দুইবার নয়;
     *  · ফোনে (sm-এর নিচে) বোতামটাই নেই — "কেবল লোগো বা ব্যাজ"; নাম আর ▾ জায়গা না পেয়ে খোঁজার আইকনের উপর চেপে বসত
     *    (ছবিতে মাপা)। ⓘ তালিকাটা তবু খোলে: ছবির মেনুর "কোম্পানি" সারি `open-company-switcher` পাঠায়, তালিকাটা এই বাক্সেই।
     * ⓘ যে রূপে বারের চিহ্ন নেই (Linear-এর পা), সেখানে আগের মতোই লোগোসহ বোতাম।
     */
    'besideMark' => false,
])

{{--
    কোম্পানি ও শাখা সুইচার — সেকশন ১৫.১৫।

    Phase 1-এই, পেছানো হয়নি। DMS-এ এটা পরে বসাতে গিয়ে দুইটা আলাদা ফিক্স
    লেগেছিল: প্রথমে সুইচ কাজই করত না, তারপর পাতা রিলোড করলে মুছে যেত।

    পছন্দটা ডাটাবেজে লেখা হয়, সেশনে নয় — তাই রিলোডেও টেকে, অন্য ডিভাইসেও।

    ── কেন শাখাটাও এখানে ─────────────────────────────────────────────────
    আগে এখানে কেবল কোম্পানি বদলানো যেত, আর শাখাটা নিচে ছোট করে লেখা থাকত —
    দেখা যেত, বদলানো যেত না। অথচ দিনের মধ্যে শাখা বদলায় বেশি: গুদাম থেকে
    কাউন্টার, কাউন্টার থেকে অফিস। বদলানোর জায়গা না থাকায় মানুষ ভুল শাখায়
    বসে এন্ট্রি দিয়ে ফেলতেন, আর ভুলটা ধরা পড়ত মাস শেষে যখন এক শাখার বিক্রি
    অন্য শাখায় দেখাত।

    ── কেন নিচে ওই লাইনটা লেখা ───────────────────────────────────────────
    "আপনি যা লিখছেন তা এই শাখার নামেই বসছে" — কারণ এটাই সুইচারের আসল
    পরিণতি, আর সেটা কোথাও লেখা না থাকলে কেউ জানত না। মেনুটা খোলার সময়ই
    কথাটা চোখে পড়া দরকার, বদলে ফেলার পরে নয়।
--}}
@php
    /*
     * ⭐ কোয়েরিগুলো এখান থেকে সরেছে — ১৮ সেপ্টেম্বর ২০২৬, নিরীক্ষার ধাপ ৪.২।
     *
     * ⛔ আগে এখানেই দুইটা কোয়েরি লেখা ছিল, আর এই কম্পোনেন্টটা **প্রতিটা
     * পাতায়** আঁকা হয়। ⚠️ ধীর পাতার কারণ খুঁজতে সবাই কন্ট্রোলার ও সার্ভিস
     * দেখে; কেউ একটা কম্পোনেন্টের `@php` ব্লক খোলে না।
     *
     * ⓘ [[ShellFacts]] `scoped`, তাই উত্তরটা **অনুরোধপ্রতি** একবার বেরোয় —
     * কম্পোনেন্টটা দুইবার আঁকলেও কোয়েরি একবারই, আর পরের পাতায় আবার তাজা।
     */
    $shell = app(\App\Core\Services\ShellFacts::class);

    $user = auth()->user();
    $companies = $shell->companies();
    $branches = $shell->branches();
    $canSwitch = $shell->canSwitch();

    // ⭐ "সব শাখা" — কেবল যাঁর নাগালে একাধিক শাখা (২৯ সেপ্টেম্বর ২০২৬)
    $viewAll = $branches->count() > 1 && (bool) ($user?->view_all_branches ?? true);

    // ⭐ শাখার নাম সবসময় — একটাই উত্তর, পাতার মাথার সাথে একই ([[ShellFacts::branchLabel()]]; ভুল ৪)
    $branchLabel = $shell->branchLabel($user, $branch);

    // ⭐ শাখার নিজের রং (মালিক, ৬ ডিসেম্বর ২০২৬ রাত) — "সব শাখা" দেখলে প্রথম রং (সোনালি)। রংটা কেবল যে রূপ চায় সে আঁকে
    //    (navy-look.css-এর `--branch-colour`); অন্য রূপে এটা অচল একটা চলক।
    $branchColour = ($branch && ! $viewAll) ? $branch->colour() : \App\Models\Branch::COLOURS[0];
    $canColour = $branch && ! $viewAll && (bool) $user?->can('system_admin.company.manage');
@endphp

{{-- ⓘ min-w-0 আর বোতামের max-w-full — ৩৭৫px-এ নামটা কেটে "…" হয়, পাশের "＋ তৈরি" বোতামের নিচে গড়িয়ে পড়ে না (লাইভ-পরখ, ২১ অক্টোবর ২০২৬) --}}
{{-- ⛔ বোতামে আর aria-label নেই (axe label-content-name-mismatch, WCAG 2.5.3 Label in Name; ১০ ডিসেম্বর ২০২৬)।
     আগে নাম ছিল কেবল "কোম্পানি বদলান", অথচ চোখে পড়ে "ট্রেড ডিপো · প্রধান ময়মনসিংহ" — মুখে বলা নামে বোতামটা ধরা যেত না।
     এখন নাম = চোখে পড়া লেখা + নিচের sr-only "কোম্পানি বদলান"; যে রূপ শাখাটা লুকায় (Material ≤১২৮০px), সেখানে নামেও থাকে না —
     নাম আর দেখা লেখা কখনো আলাদা হয় না। দেখতে কিছুই বদলায়নি। --}}
<div x-data="{ open: false }" class="relative min-w-0" data-company-branch
     @open-company-switcher.window="open = true">
    <button type="button"
            @click="open = !open"
            @keydown.escape.window="open = false"
            :aria-expanded="open"
            aria-haspopup="menu"
            @class([
                'flex min-h-(--spacing-touch) min-w-0 max-w-full items-center gap-2 rounded-(--radius-field) px-2 transition-colors',
                'max-sm:hidden' => $besideMark,
                'hover:bg-(--color-surface-hover)' => $canSwitch,
                'cursor-default' => ! $canSwitch,
            ])
            @if (! $canSwitch) disabled @endif>

        {{-- গ্রাহকের নিজের লোগো — ABOS-এর নয়। প্রোডাক্টের মার্ক সাইডবারের
             মাথায়; এখানে ব্যবহারকারী দেখে সে কোন প্রতিষ্ঠানের হয়ে কাজ
             করছে, আর নামের পাশে লোগোটা সেটা এক নজরে বলে।

             ঘরটা ৪০px — টপবার ৬৪px, পাশের নাম+শাখা ব্লকও প্রায় ততটাই।
             max-w ১২৮px, ৬৪px নয়: চওড়া লকআপ (৬:১ বা তার বেশি) সরু ঘরে
             উচ্চতা পায় না, তখন লেখাটা দাগ হয়ে যায়। --}}
        @if (! $besideMark && ($logoUrl = $company->logoUrl()))
            <img src="{{ $logoUrl }}" alt=""
                 class="h-10 w-auto max-w-32 shrink-0 object-contain" aria-hidden="true">
        @endif

        {{--
            কোম্পানি ও শাখা **এক লাইনে**, বন্ধনীতে।

            ── কেন দুই লাইন থেকে সরে আসা ────────────────────────────────
            আগে নামটা উপরে আর শাখাটা নিচে পিল-ব্যাজে বসত। যুক্তি ছিল
            "ব্যাজ বলে এটা বদলানো যায়" — আর ওটা ভুল ছিল না, কিন্তু দাম
            ছিল দুই লাইন, অর্থাৎ ৫৬px মাথা।

            আসল ERP-গুলোর শেল বার এক লাইনের: Fiori ৪৪px, Odoo ৪৬। দুই
            লাইনের কারণে আমাদের মাথা কোনোদিন ওদের মাপে নামতে পারত না,
            আর নকলটা ওখানেই আটকে যেত।

            মালিকের সমাধান, ২১ আগস্ট: পাশাপাশি লিখে বন্ধনীতে —
            "ট্রেড ডিপো (প্রধান ময়মনসিংহ)"। তথ্য একটাও হারায়নি, উচ্চতা
            অর্ধেক, আর বন্ধনীটা নিজেই বলে ভেতরেরটা বাইরেরটার অংশ।

            শাখার রংটা ম্লান রাখা — নাম আগে পড়া হোক, শাখা তার পরে।
        --}}
        <span data-company-text class="flex min-w-0 max-w-64 flex-col items-start text-start leading-tight">
            <span data-company-name class="max-w-full truncate font-bold text-(--color-ink)" style="font-size: 15px;">{{ $company->name() }}@if ($canSwitch)<svg viewBox="0 0 24 24" data-company-chev class="ms-1.5 hidden size-4 shrink-0 align-middle" aria-hidden="true"><path d="M8 9.5 12 5.5l4 4M8 14.5l4 4 4-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>@endif</span>
            @if ($branchLabel)
                <span data-shell-branch class="mt-0.5 inline-flex max-w-full items-center gap-1 truncate rounded-full px-2 text-2xs font-semibold"
                      style="background: var(--color-topbar-pill-bg); border: 1px solid var(--color-topbar-pill-border); color: var(--color-topbar-pill-ink); --branch-colour: {{ $branchColour }};">
                    <span class="size-1.5 rounded-full" data-branch-dot style="background: var(--color-topbar-pill-dot);" aria-hidden="true"></span><span data-shell-branch-name class="truncate"{!! ($viewAll || ! $branch) ? ' data-all-branches' : '' !!}>{{ $branchLabel }}</span>
                    @if ($canSwitch)
                        <svg viewBox="0 0 24 24" data-branch-chev class="hidden size-4 shrink-0 fill-current" aria-hidden="true"><path d="M7 10l5 5 5-5H7Z"/></svg>
                    @endif
                </span>
            @endif
        </span>

        @if ($canSwitch)
            {{-- ⓘ নামের শেষ অংশ — কেবল পর্দা-পাঠকে; বদলানো না গেলে (বোতাম disabled) এই কথাও নেই --}}
            <span class="sr-only">, {{ __('core.company.switch') }}</span>
            {{-- দুই দিকের তীর, নিচের ক্যারেট নয়: ক্যারেট বলে "আরও আছে",
                 এটা বলে "বদলানো যায়" — আর কাজটা বদলানোই। --}}
            <svg viewBox="0 0 24 24" class="size-5 shrink-0 fill-(--color-ink-muted)" aria-hidden="true">
                <path d="M7 7h11.17l-2.58-2.59L17 3l5 5-5 5-1.41-1.41L18.17 9H7V7Zm10 10H5.83l2.58 2.59L7 21l-5-5 5-5 1.41 1.41L5.83 15H17v2Z"/>
            </svg>
        @endif
    </button>

    @if ($canSwitch)
        <div x-show="open"
             x-cloak
             @click.outside="open = false"
             role="menu"
             {{-- ⓘ ফোনে বারের পাশে বোতামটা নেই (`besideMark`), তাই তালিকা বারের ঠিক নিচে, পর্দার দুই কিনারা ধরে — নইলে শূন্য-উঁচু
                  বাক্স থেকে ঝুলে বারের মাঝখানে বসত --}}
             @class([
                 'pops-onto-page absolute start-0 top-full z-40 mt-1 w-72 overflow-hidden rounded-(--radius-card) border',
                 'border-(--color-border) bg-(--color-surface-card) py-1 shadow-(--shadow-overlay)',
                 'max-sm:fixed max-sm:inset-x-2 max-sm:top-[calc(var(--spacing-header)_+_4px)] max-sm:mt-0 max-sm:w-auto' => $besideMark,
             ])>

            {{-- ── কোম্পানি ── --}}
            @if ($companies->count() > 1)
                <p class="px-3 pb-1 pt-2 text-2xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                    {{ __('core.company.company') }}
                </p>

                @foreach ($companies as $option)
                    <form method="POST" action="{{ route('company.switch') }}">
                        @csrf
                        <input type="hidden" name="company_id" value="{{ $option->id }}">

                        {{-- চলতি কোম্পানিটাও তালিকায় থাকে, টিক সহ।

                             বাদ দিলে মানুষ দেখত কেবল "অন্যগুলো", আর কোনটায়
                             আছে তা মেলাতে হত উপরের নামের সাথে। তালিকায়
                             নিজেকে দেখতে পাওয়াটাই উত্তরটা দিয়ে দেয়। --}}
                        <button type="submit" role="menuitem"
                                @class([
                                    'flex min-h-(--spacing-touch) w-full items-center gap-2 px-3 text-start text-sm',
                                    'transition-colors hover:bg-(--color-surface-hover)',
                                    'font-semibold' => $option->id === $company->id,
                                ])>
                            @if ($optionLogo = $option->logoUrl())
                                <img src="{{ $optionLogo }}" alt=""
                                     class="h-6 w-auto max-w-16 shrink-0 object-contain" aria-hidden="true">
                            @endif

                            <span class="min-w-0 flex-1 truncate">{{ $option->name() }}</span>

                            @if ($option->id === $company->id)
                                <svg viewBox="0 0 24 24" class="size-4 shrink-0 fill-(--color-brand-500)"
                                     aria-hidden="true">
                                    <path d="m9 16.2-3.5-3.5-1.4 1.4L9 19 20 8l-1.4-1.4L9 16.2Z"/>
                                </svg>
                            @endif
                        </button>
                    </form>
                @endforeach
            @endif

            {{-- ── শাখা ── --}}
            @if ($branches->count() > 1)
                <p class="border-t border-(--color-border) px-3 pb-1 pt-2 text-2xs font-semibold
                          uppercase tracking-wide text-(--color-ink-muted)">
                    {{ __('core.company.branch_of', ['company' => $company->name()]) }}
                </p>

                <form method="POST" action="{{ route('branch.switch') }}">
                    @csrf
                    <input type="hidden" name="branch_id" value="all">

                    <button type="submit" role="menuitem"
                            @class([
                                'flex min-h-(--spacing-touch) w-full items-center gap-2 px-3 text-start text-sm',
                                'transition-colors hover:bg-(--color-surface-hover)',
                                'font-semibold' => $viewAll,
                            ])>
                        <span @class([
                            'h-4 w-1 shrink-0 rounded-full',
                            'bg-(--color-brand-500)' => $viewAll,
                            'bg-(--color-border)' => ! $viewAll,
                        ])></span>

                        <span class="min-w-0 flex-1 truncate">{{ __('core.company.all_branches') }}</span>
                    </button>
                </form>

                @foreach ($branches as $option)
                    <form method="POST" action="{{ route('branch.switch') }}">
                        @csrf
                        <input type="hidden" name="branch_id" value="{{ $option->id }}">

                        <button type="submit" role="menuitem"
                                @class([
                                    'flex min-h-(--spacing-touch) w-full items-center gap-2 px-3 text-start text-sm',
                                    'transition-colors hover:bg-(--color-surface-hover)',
                                    'font-semibold' => ! $viewAll && $option->id === $branch?->id,
                                ])>
                            {{-- ছোট দাগটা কেবল সাজ নয়: লোগোর জায়গাটা ধরে
                                 রাখে, তাই কোম্পানি আর শাখার সারিগুলো এক
                                 রেখায় বসে। --}}
                            <span data-branch-bar @class([
                                'h-4 w-1 shrink-0 rounded-full',
                                'bg-(--color-brand-500)' => ! $viewAll && $option->id === $branch?->id,
                                'bg-(--color-border)' => $viewAll || $option->id !== $branch?->id,
                            ])></span>

                            <span class="min-w-0 flex-1 truncate" data-branch-option style="--branch-colour: {{ $option->colour() }}">{{ $option->name() }}</span>

                            @if (! $viewAll && $option->id === $branch?->id)
                                <svg viewBox="0 0 24 24" class="size-4 shrink-0 fill-(--color-brand-500)"
                                     aria-hidden="true">
                                    <path d="m9 16.2-3.5-3.5-1.4 1.4L9 19 20 8l-1.4-1.4L9 16.2Z"/>
                                </svg>
                            @endif
                        </button>
                    </form>
                @endforeach
            @endif

            {{-- ⭐ এই শাখার রং — আটটা রঙিন বাক্স, চাপলেই বসে (মালিক, ৬ ডিসেম্বর ২০২৬ রাত; নমুনা ২)। কেবল যিনি শাখা সাজাতে পারেন,
                 আর কেবল যে রূপ শাখাকে রঙে আঁকে (navy-look.css `[data-branch-colours]` দেখায়; অন্য রূপে লুকানো, কারণ সেখানে রং দেখা যায় না) --}}
            @if ($canColour)
                <form method="POST" action="{{ route('branch.colour') }}" data-branch-colours
                      class="hidden border-t border-(--color-border) px-3 pb-2 pt-2">
                    @csrf
                    <p class="pb-1.5 text-2xs font-semibold text-(--color-ink-muted)">{{ __('core.company.branch_colour', ['branch' => $branch->name()]) }}</p>
                    <div class="grid grid-cols-8 gap-1.5">
                        @foreach (\App\Models\Branch::COLOURS as $i => $swatch)
                            <button type="submit" name="colour" value="{{ $swatch }}" role="menuitemradio"
                                    aria-checked="{{ $swatch === $branchColour ? 'true' : 'false' }}"
                                    aria-label="{{ __('core.company.colour_n', ['n' => $i + 1]) }}"
                                    title="{{ __('core.company.colour_n', ['n' => $i + 1]) }}"
                                    data-branch-swatch
                                    class="size-7 rounded-[8px] border-2 border-transparent hover:border-(--color-ink-muted) aria-checked:border-(--color-ink)
                                           focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)"
                                    style="background: {{ $swatch }}"></button>
                        @endforeach
                    </div>
                </form>
            @endif

            <p class="border-t border-(--color-border) px-3 py-2 text-2xs leading-relaxed text-(--color-ink-muted)">
                {{ __('core.company.stamped_with_branch') }}
            </p>
        </div>
    @endif
</div>
