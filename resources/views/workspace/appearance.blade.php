{{--
    চেহারা — ব্যবহারকারীর নিজের পর্দার রং ও থিম।

    কোম্পানির সেটিং নয়, ব্যক্তির: এক ডিপোর একটা কম্পিউটারে দিনে তিনজন
    বসে, আর যে নীল-সবুজের পার্থক্য বোঝে না তাকে অন্যজনকে অনুরোধ করতে
    হবে না। Control Panel-এ নেই সেই কারণেই — ওটা কোম্পানির জিনিস।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('core.appearance.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('core.appearance.title')"
                          :subtitle="__('core.appearance.subtitle')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ __('core.appearance.saved') }}
        </div>
    @endif

    <form method="POST" action="{{ route('appearance.save') }}" class="space-y-4">
        @csrf

        {{--
            চেহারা — সবার আগে, আর কারণটা ক্রমেই লেখা।

            এই একটা বাছাই বাকি সবগুলোকে ঘিরে রাখে: চেহারা বদলালে
            অ্যাকসেন্ট একই রংয়েও অন্যরকম বসে, ঘনত্ব বদলায়, ধার বদলায়।
            রং আগে বেছে তারপর চেহারা বদলালে মানুষটাকে দুইবার বাছতে
            হত।
        --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('core.appearance.ui') }}</h2>
            <p class="mt-0.5 mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ __('core.appearance.ui_note') }}
            </p>

            {{--
                রূপের নিজের রং — টিক দিলে বসে।

                ডিফল্টে টিক দেওয়া, কারণ বেশিরভাগ মানুষ রূপটা বাছেন
                "ওই ERP-র মতো দেখতে চাই" বলে, আর ওই ERP-র রংটাই তার
                অর্ধেক। যিনি নিজের রং ঠিক করে রেখেছেন, তিনি টিক তুলে
                দেবেন — আর তখন নিচের রঙের সারিটাই শেষ কথা।
            --}}
            <label class="mb-3 inline-flex items-center gap-2 text-sm">
                <input type="checkbox" name="match_accent" value="1" checked
                       class="size-4 rounded-(--radius-field) border-(--color-border)">
                <span>{{ __('core.appearance.match_accent') }}</span>
            </label>

            {{--
                দুইটা দল — যেগুলো বিন্যাস বদলায়, আর যেগুলো কেবল রং।

                ── কেন ভাগটা দরকার ─────────────────────────────────────
                আগে দশটা কার্ড এক গ্রিডে বসত, আর দেখে বোঝার উপায় ছিল না
                কোনটা কী করবে। Navy বাছলে কেবল রং বদলায়; Apps বাছলে গোটা
                শেলটাই — সাইডবার উধাও, উপরে বেগুনি বার, লঞ্চার শিট।

                দুইটাকে একইভাবে দেখানো মানে বাছাইটা আন্দাজে করানো। কেউ
                "একটু অন্য রং চাই" ভেবে Apps বেছে ফেলতেন, আর গোটা ERP
                অচেনা হয়ে যেত।

                ── দলটা কোথা থেকে আসে ──────────────────────────────────
                `Ui::changesArrangement()` — হাতে লেখা কোনো তালিকা নয়।
                নতুন রূপ যোগ হলে সে নিজে থেকেই ঠিক দলে বসে।
            --}}
            @php
                /*
                 * `preserveKeys: true` — আর এটা বাদ দেওয়া যাবে না।
                 *
                 * `groupBy()` ডিফল্টে মূল চাবিগুলো ফেলে দিয়ে ০,১,২…
                 * বসায়। এখানে চাবিটাই রূপের নাম (`navy`, `apps`), আর
                 * সেটাই কার্ডের রেডিওর `value` হয়।
                 *
                 * ছাড়া চালিয়ে দেখা গেল রেডিওগুলোর মান হয়ে গেছে ০,১,২ —
                 * অর্থাৎ **কোনো রূপই আর বাছাই করা যেত না**, আর সেভ
                 * করলে `clean()` সবটাকে ডিফল্টে নামিয়ে দিত।
                 *
                 * পাতাটা দেখতে নিখুঁত ছিল: দুইটা শিরোনাম, ৮ ও ২টা কার্ড,
                 * সব রং ঠিক। ধরা পড়েছে ব্রাউজারে রেডিও খুঁজতে গিয়ে।
                 */
                /*
                 * ⭐ মালিক, ১৮ নভেম্বর ২০২৬ রাত: এক গ্রিডে, সারিতে চারটা, তাঁর ক্রমে — ১ ABOS Navy, ২ ABOS Blue, ৩ ABOS Rose, ৪ Dynamic,
                 *   ৫ Odoo, ৬ SAP, ৭ NetSuite, তারপর Redwood, Salesforce, Linear, শেষে Classic ([[Ui::APPEARANCE_ORDER]])।
                 * ⓘ আগে দুই দলে ("সাজ বদলায়" / "কেবল রং") — মালিকের ক্রম দুই দল মিশিয়ে, তাই একটাই গ্রিড; চাবিগুলো রূপের নাম থাকে
                 *   (`collect()`-এ `groupBy` নেই, তাই রেডিওর মান আর সংখ্যা হয় না)।
                 */
                $group = collect($uis);
            @endphp

            @foreach ([1] as $_)
                @if ($group->isNotEmpty())
                    {{-- ⓘ Managio-র পাঁচটা রূপ এক সারিতে (মালিক, ১৫ ডিসেম্বর ২০২৬: "এক লাইনে দিলে ভালো হবে") --}}
                    <div @class(['grid gap-3 sm:grid-cols-2', 'lg:grid-cols-5' => config('abos.login_brand') === 'managio', 'lg:grid-cols-4' => config('abos.login_brand') !== 'managio']) data-look-grid>
                        @foreach ($group as $key => $ui)
                            @include('workspace.partials.ui-card', [
                                'key' => $key,
                                'ui' => $ui,
                                'selected' => $key === $current['ui'],
                            ])
                        @endforeach
                    </div>
                @endif
            @endforeach
        </section>

        {{--
            কোম্পানির নিজের রূপ — থাকলে তবেই।

            ── কেন আলাদা একটা ভাগ, একই গ্রিডে মিশিয়ে নয় ─────────────────
            দশটা কোড-রূপ আমাদের লেখা ও অপরিবর্তনীয়; এগুলো কোম্পানির
            নিজের, আর কাল বদলে যেতে পারে। এক গ্রিডে মিশিয়ে দিলে মানুষ
            বুঝতেন না কোনটা কোনটা — আর "আমাদেরটা কে বদলাল" প্রশ্নের
            উত্তর খুঁজতে গিয়ে দশটা কার্ড ঘেঁটে দেখতেন।

            ── কেন খালি থাকলে ভাগটাই থাকে না ─────────────────────────────
            বেশিরভাগ কোম্পানি কোনোদিন নিজের রূপ বানাবে না। একটা খালি
            শিরোনাম রেখে দিলে প্রতিটা ব্যবহারকারী প্রতিবার একটা
            অনুপস্থিত জিনিস পড়তেন।
        --}}
        @if ($skins->isNotEmpty())
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('core.look.title') }}</h2>
                <p class="mt-0.5 mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                    {{ __('core.look.mine_note') }}
                </p>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($skins as $skin)
                        {{-- নমুনার গড়নটা গোড়ার কোড-রূপ থেকে — ঘনত্ব ও মেনুর
                             জায়গা ওখান থেকেই নামে। নাম ও ব্লার্ব তার নিজের। --}}
                        @include('workspace.partials.ui-card', [
                            'key' => $skin->public_id,
                            'ui' => array_replace(
                                \App\Core\Support\Ui::all()[$skin->rootLook()],
                                [
                                    'label' => $skin->name,
                                    'blurb' => __('core.look.stands_on', [
                                        'name' => __('core.ui.'.$skin->rootLook()),
                                    ]),
                                    'imitates' => null,
                                ],
                            ),
                            'selected' => $skin->public_id === $current['ui'],
                        ])
                    @endforeach
                </div>
            </section>
        @endif

        {{-- রং --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('core.appearance.accent') }}</h2>
            <p class="mt-0.5 mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ __('core.appearance.accent_note') }}
            </p>

            <div class="flex flex-wrap gap-2">
                @foreach ($accents as $key => $accent)
                    <label class="group flex min-h-(--spacing-touch) cursor-pointer select-none items-center gap-2
                                  rounded-(--radius-field) border border-(--color-border) px-3 transition-colors
                                  hover:bg-(--color-surface-hover)
                                  has-[:checked]:border-(--color-brand-500)
                                  has-[:checked]:bg-(--color-surface-selected)
                                  has-[:focus-visible]:outline-2
                                  has-[:focus-visible]:outline-offset-2
                                  has-[:focus-visible]:outline-(--color-brand-500)">
                        <input type="radio" name="accent" value="{{ $key }}"
                               @checked($key === $current['accent'])
                               class="sr-only"
                               data-action="submit-form">

                        <span class="size-5 shrink-0 rounded-full ring-1 ring-black/10"
                              style="background: {{ $accent['swatch'] }}" aria-hidden="true"></span>

                        <span class="text-sm">{{ __($accent['label']) }}</span>

                        <span class="hidden text-(--color-brand-500) group-has-[:checked]:inline"
                              aria-hidden="true">✓</span>
                    </label>
                @endforeach
            </div>

            {{-- ⭐ নিজের রং — হাতে বাছা একটা রং থেকে পুরো ধাপ, তালিকার রঙের একই পাহারায় ([[AccentRamp]], [[accent-ramp.js]]; মালিক, ২০ ডিসেম্বর
                 ২০২৬)। বাছলেই গোটা পাতায় নমুনা; "রাখুন" চাপলে কেবল এই মানুষের জন্য রাখা। রং বাছার ঘর টপ বারের নামের রঙের একই। --}}
            @php
                $customAccent = \App\Core\Support\AccentRamp::valid((string) $current['accent']) ? strtolower((string) $current['accent']) : '';
            @endphp
            <div x-data="accentPicker" data-current="{{ $customAccent }}" data-accent-custom class="mt-4 max-w-md space-y-2">
                <label class="group flex min-h-(--spacing-touch) w-fit cursor-pointer select-none items-center gap-2 rounded-(--radius-field) border
                              border-(--color-border) px-3 transition-colors hover:bg-(--color-surface-hover) has-[:checked]:border-(--color-brand-500)
                              has-[:checked]:bg-(--color-surface-selected) has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2
                              has-[:focus-visible]:outline-(--color-brand-500)">
                    <input type="radio" name="accent" x-bind:value="hex" x-bind:checked="chosen" class="sr-only" @checked($customAccent !== '')>
                    <span data-accent-custom-dot class="size-5 shrink-0 rounded-full ring-1 ring-black/10" aria-hidden="true"></span>
                    <span class="text-sm">{{ __('core.accent.custom') }}</span>
                    <span class="hidden text-(--color-brand-500) group-has-[:checked]:inline" aria-hidden="true">✓</span>
                </label>
                <div x-ref="sv" data-picker-sv tabindex="0" role="slider" aria-valuemin="0" aria-valuemax="100"
                     aria-label="{{ __('core.appearance.custom_box') }}" x-bind:aria-valuetext="hexField"
                     @pointerdown="svDown" @pointermove="svMove" @pointerup="svUp" @pointercancel="svUp" @keydown="svKey">
                    <span data-picker-knob></span>
                </div>
                <label class="block">
                    <span class="sr-only">{{ __('core.appearance.custom_hue') }}</span>
                    <input type="range" min="0" max="360" step="1" x-model="hue" @input="hueInput" data-picker-hue>
                </label>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label class="flex items-center gap-2">
                        <span>Hex</span>
                        <input type="text" x-model="hexField" @input="hexInput" maxlength="7" spellcheck="false" autocomplete="off" x-bind:aria-invalid="hexBad"
                               class="w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-sm">
                    </label>
                    <x-ui.button type="submit" tone="primary" data-accent-custom-save>{{ __('core.appearance.custom_save') }}</x-ui.button>
                </div>
                <p x-show="hexBad" x-cloak class="text-xs text-(--color-danger)">{{ __('core.appearance.custom_bad') }}</p>
                <p x-show="adjusted" x-cloak role="status" class="text-xs text-(--color-ink-muted)" data-accent-custom-warn>{{ __('core.appearance.custom_low_contrast') }}</p>
            </div>
        </section>

        {{-- থিম --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('core.appearance.theme') }}</h2>
            <p class="mt-0.5 mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ __('core.appearance.theme_note') }}
            </p>

            <div class="flex flex-wrap gap-2">
                @foreach (['light', 'dark'] as $theme)
                    <label class="group flex min-h-(--spacing-touch) cursor-pointer select-none items-center gap-2
                                  rounded-(--radius-field) border border-(--color-border) px-4 transition-colors
                                  hover:bg-(--color-surface-hover)
                                  has-[:checked]:border-(--color-brand-500)
                                  has-[:checked]:bg-(--color-surface-selected)
                                  has-[:focus-visible]:outline-2
                                  has-[:focus-visible]:outline-offset-2
                                  has-[:focus-visible]:outline-(--color-brand-500)">
                        <input type="radio" name="theme" value="{{ $theme }}"
                               @checked($theme === $current['theme'])
                               class="sr-only"
                               data-action="submit-form">
                        <span class="text-sm">{{ __('core.appearance.' . $theme) }}</span>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- ⭐ তালিকার সারি — সাধারণ না ঘন; সব তালিকায় একবারে (পরিকল্পনা §৩.১; আগে প্রতিটা তালিকার বারে বোতাম ছিল) --}}
        <section data-boxed data-density class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('core.appearance.density') }}</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach (['0' => __('core.appearance.density_normal'), '1' => __('core.appearance.density_compact')] as $value => $label)
                    <label class="group flex min-h-(--spacing-touch) cursor-pointer select-none items-center gap-2
                                  rounded-(--radius-field) border border-(--color-border) px-4 transition-colors
                                  hover:bg-(--color-surface-hover)
                                  has-[:checked]:border-(--color-brand-500)
                                  has-[:checked]:bg-(--color-surface-selected)">
                        <input type="radio" name="compact_rows" value="{{ $value }}"
                               @checked((string) (int) $current['compact_rows'] === $value)
                               class="sr-only" data-action="submit-form">
                        <span class="text-sm">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- ভাষা — এখানেও, কারণ ব্যবহারকারী "চেহারা"-তেই এটা খোঁজে --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('core.appearance.language') }}</h2>

            <div class="mt-3 flex flex-wrap gap-2">
                @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $label)
                    <label class="group flex min-h-(--spacing-touch) cursor-pointer select-none items-center gap-2
                                  rounded-(--radius-field) border border-(--color-border) px-4 transition-colors
                                  hover:bg-(--color-surface-hover)
                                  has-[:checked]:border-(--color-brand-500)
                                  has-[:checked]:bg-(--color-surface-selected)
                                  has-[:focus-visible]:outline-2
                                  has-[:focus-visible]:outline-offset-2
                                  has-[:focus-visible]:outline-(--color-brand-500)">
                        <input type="radio" name="locale" value="{{ $code }}"
                               @checked($code === $current['locale'])
                               class="sr-only"
                               data-action="submit-form">
                        <span class="text-sm">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- বোতামটা থাকে, কিন্তু আর একমাত্র পথ নয়।

             প্রতিটা বাছাই এখন ক্লিকেই বসে যায় (Ava যেমন করে)। বোতামটা
             রাখা হয়েছে দুই কারণে: JavaScript বন্ধ থাকলে এটাই একমাত্র
             উপায়, আর অভ্যাসে যিনি সংরক্ষণ খোঁজেন তিনি যেন খালি হাতে
             না ফেরেন। --}}
        <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
    </form>
</x-layouts.app>
