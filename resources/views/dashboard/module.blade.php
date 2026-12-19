{{--
    যেকোনো মডিউলের ড্যাশবোর্ড — একটাই পর্দা।

    ── কেন একটাই ব্লেড, বারোটা নয় ───────────────────────────────────────
    বারোটা ব্লেড মানে বারো রকম ফাঁক, বারো রকম শিরোনামের মাপ, আর ছয় মাস
    পরে এমন কয়েকটা পর্দা যেগুলো এক পরিবারের মনে হয় না। কেউ ইচ্ছে করে
    সেটা করত না — তবু হত, কারণ প্রতিটা নতুন পর্দা আগেরটা কপি করে শুরু
    হয় আর একটু করে সরে যায়।

    এখানে মডিউল কেবল বলে **কোন সংখ্যাগুলো**; সাজানোটা কোরের।

    ── ক্রমটা বাঁধা: সংখ্যা → পট → তালিকা ───────────────────────────────
    পর্দায় ঢুকে প্রথম প্রশ্ন "আজ কেমন আছি" (সংখ্যা), তারপর "কেন এমন"
    (ধারা ও ভাগ), শেষে "এখন কী করব" (তালিকা)। উল্টো সাজালে পাতাটা
    কাজের তালিকা দিয়ে শুরু হত, অথচ সেটা তৃতীয় প্রশ্ন।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $dashboard->title }}</x-slot:title>

    {{-- ⛔ শিরোনাম আর উপশিরোনাম নেই — মালিক, ১০ নভেম্বর ২০২৬ রাত: ড্যাশবোর্ড "একদম প্লেন থাকবে" ([[dashboard.module-v2]]) --}}
    @php view()->share('ownBoard', $dashboard->stats === [] && $dashboard->panels === [] && $dashboard->sections !== []); @endphp

    {{-- ⭐ SAP রূপে এই পাতাই স্পেসের পাতা — মাথায় মেনুর ভাগ আর টালি, নিচে ড্যাশবোর্ড হুবহু (মালিক, ২০ নভেম্বর ২০২৬; [[FioriLaunchpad]]) --}}
    @if (\App\Core\Support\FioriLaunchpad::on())
        <x-fiori.sections :sections="\App\Core\Support\FioriLaunchpad::sections(\App\Core\Support\FioriLaunchpad::space($menu, $module) ?? [])" kind="page" />
    @endif

    {{-- ── দ্রুত কাজ ───────────────────────────────────────────────
         সবার উপরে: মানুষ প্রায়ই ড্যাশবোর্ডে আসেন কিছু **করতে**, আর
         সংখ্যাগুলো পেরিয়ে নামতে হলে পরেরবার তিনি সোজা মেনুতে যান।
         যে কাজের চাবি নেই সেই টাইল ইঞ্জিনেই বাদ পড়ে। --}}
    {{-- ⭐ সব সেটিং জুড়ে খোঁজা — ড্যাশবোর্ড চাইলে (কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ৩) --}}
    @if ($dashboard->search)
        <form method="GET" action="{{ $dashboard->search['action'] }}" data-dashboard-search role="search" class="mb-4 flex max-w-xl gap-2">
            <label class="sr-only" for="dashboard-search">{{ $dashboard->search['placeholder'] }}</label>
            <input id="dashboard-search" type="search" name="{{ $dashboard->search['name'] }}" placeholder="{{ $dashboard->search['placeholder'] }}"
                   class="h-(--spacing-field) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.search') }}</x-ui.button>
        </form>
    @endif

    {{-- ⭐ মডিউলের নিজের অংশ, মাথায় (`place` = top) — অর্থের তহবিলের ঘর (মালিকের অনুমোদিত নমুনা, ১০ নভেম্বর ২০২৬); পাশাপাশি সারিতে --}}
    {{-- ⭐ সমস্যা কেন্দ্র সবার নিচে, চার্ট সবার উপরে — মালিক, ১ ডিসেম্বর ২০২৬: "সব জায়গাতে সমস্যা কেন্দ্রগুলো সবার নিচে রাখার জন্য
         বলছিলাম, আর গ্রাফগুলো সবার উপরে"। ⓘ প্রতিটা বোর্ডের সমস্যা কেন্দ্রের সারি `*.board-top` (বিক্রয়, হিসাব, মজুদ) — উপরের সারি থেকে
         সরে পাতার একদম শেষে নিজের ঘরে ([[problemSections]]); বাকি সারি (চার্ট) আগের ক্রমেই উপরে। কোনো অঙ্ক বাদ যায় না। --}}
    @php
        $isProblemRow = fn (array $s) => str_ends_with((string) $s['view'], '.board-top');
        $problemSections = array_values(array_filter($dashboard->sections, fn (array $s) => ($s['place'] ?? 'bottom') === 'top' && $isProblemRow($s)));
        $topSections = array_values(array_filter($dashboard->sections, fn (array $s) => ($s['place'] ?? 'bottom') === 'top' && ! $isProblemRow($s)));
    @endphp
    @if ($topSections !== [])
        <div data-top-sections style="display: flex; flex-wrap: wrap; gap: 16px; align-items: stretch; margin-bottom: 16px">
            @foreach ($topSections as $section)
                @include($section['view'], value($section['data']))
            @endforeach
        </div>
    @endif

    @if ($dashboard->tiles !== [])
        <div class="mb-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach (array_filter($dashboard->tiles, fn ($t) => \App\Core\Support\OpenLink::of($t->href) !== '') as $tile)
                {{-- ⓘ `data-tile` — পরীক্ষা যেন ক্লাসের নাম ধরে না ঝুলে থাকে।
                     ⚠️ পাতার অন্যত্রও একই ঠিকানা থাকতে পারে (মেনুতে), তাই
                     "প্রথম বোতামটা কোথায় নামে" প্রশ্নটা গোটা পাতা খুঁজে বলা যায় না। --}}
                <a href="{{ $tile->href }}" data-boxed data-tile
                   class="flex items-center gap-3 rounded-(--radius-card) border border-(--color-brand-500)
                          bg-(--color-surface-hover) px-4 py-3 text-sm font-semibold text-(--color-brand-700)">
                    @if ($tile->icon)
                        <x-ui.icon :name="$tile->icon" :size="18" />
                    @endif
                    {{ $tile->label }}
                </a>
            @endforeach
        </div>
    @endif

    {{-- ── সংখ্যা ─────────────────────────────────────────────────── --}}
    @if ($dashboard->stats !== [])
        {{-- ⭐ ছয়টা হলে বড় পর্দায় এক লাইনে — মালিক, ১ অক্টোবর ২০২৬ (মজুদের ড্যাশবোর্ড); সংখ্যা একটু ছোট, যাতে সরু ঘরে ভাঙে না --}}
        {{-- ⭐ নয়-দশটা হলে বড় পর্দায় দুই লাইনে (৫ + ৪) — মালিক, ১ অক্টোবর ২০২৬ (হিসাবের ড্যাশবোর্ড) --}}
        @php
            $six = count($dashboard->stats) === 6;
            $five = in_array(count($dashboard->stats), [9, 10], true);
        @endphp
        {{-- ⓘ `data-stat-grid` — পরীক্ষা সংখ্যার ঘরটাই ধরে, টাইলের ঘর নয় --}}
        <div data-stat-grid @class([
            'mb-3 grid gap-3 sm:grid-cols-2',
            'lg:grid-cols-3 xl:grid-cols-6' => $six,
            'lg:grid-cols-3 xl:grid-cols-5' => $five,
            'xl:grid-cols-4' => ! $six && ! $five,
        ])>
            @foreach ($dashboard->stats as $stat)
                <{{ \App\Core\Support\OpenLink::of($stat->href) !== '' ? 'a' : 'div' }}
                    @if (\App\Core\Support\OpenLink::of($stat->href) !== '') href="{{ $stat->href }}" @endif
                    data-boxed
                    class="block rounded-(--radius-card) border border-(--color-border)
                           bg-(--color-surface-card) px-4 py-3">
                    <div class="text-xs text-(--color-ink-muted)">{{ $stat->label }}</div>
                    <div @class([
                        'mt-1 font-semibold tabular-nums',
                        'text-2xl' => ! $six && ! $five,
                        'text-xl' => $six || $five,
                        'text-(--color-badge-success-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::GOOD,
                        'text-(--color-badge-warning-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::WARN,
                        'text-(--color-badge-danger-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::BAD,
                    ])>{{ $stat->value ?? '—' }}</div>

                    @php $change = $stat->change(); @endphp
                    @if ($change !== null)
                        {{--
                            তুলনাটা সংখ্যার ঠিক নিচে, ব্যাখ্যার উপরে।

                            ⚠️ **উপরের তীর সবসময় সবুজ নয়।** বিক্রয় বাড়া
                            ভালো, বকেয়া বাড়া খারাপ — তাই রংটা আসে
                            সংখ্যাটার নিজের `tone` থেকে, দিক থেকে নয়।
                            দিক দেখে রং দিলে "বকেয়া ▲২১%" সবুজ হয়ে
                            যেত, আর পর্দাটা খারাপ খবরকে ভালো দেখাত।
                        --}}
                        <div @class([
                            'mt-1 text-2xs',
                            'text-(--color-badge-danger-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::BAD,
                            'text-(--color-badge-warning-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::WARN,
                            'text-(--color-badge-success-ink)' => $stat->tone !== \App\Core\Engines\Dashboard\Stat::BAD
                                && $stat->tone !== \App\Core\Engines\Dashboard\Stat::WARN && $change >= 0,
                            'text-(--color-ink-muted)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::NEUTRAL
                                && $change < 0,
                        ])>
                            {{ $change >= 0 ? '▲' : '▼' }} {{ number_format(abs($change), 1) }}%
                            @if ($stat->previousLabel) <span class="text-(--color-ink-muted)">{{ $stat->previousLabel }}</span> @endif
                        </div>
                    @endif

                    {{--
                        ব্যাখ্যাটা বাধ্যতামূলক ([[Stat]]-এর কনস্ট্রাক্টরে),
                        তাই এখানে শর্ত নেই — শর্ত থাকলে কেউ ভাবত ওটা
                        ঐচ্ছিক, আর একদিন ব্যাখ্যাহীন একটা সংখ্যা বসে যেত।
                    --}}
                    <div class="mt-1 text-2xs text-(--color-ink-muted)">{{ $stat->hint }}</div>
                </{{ \App\Core\Support\OpenLink::of($stat->href) !== '' ? 'a' : 'div' }}>
            @endforeach
        </div>
    @endif

    {{-- ⭐ গাঢ় বাক্সের তালিকা — হোমের "হাতে ও ব্যাংকে মোট"-এর রূপে, পুরো সারি জুড়ে, সংখ্যার ঠিক নিচে (মালিক, ৬ অক্টোবর ২০২৬) --}}
    @foreach ($dashboard->listings as $listing)
        @if ($listing->hero)
            <div class="mb-3"><x-dashboard.hero-listing :listing="$listing" /></div>
        @endif
    @endforeach

    {{-- ── পট: ধারা ও ভাগ ─────────────────────────────────────────── --}}
    @if ($dashboard->panels !== [])
        <div class="mb-3 grid gap-3 lg:grid-cols-3">
            @foreach ($dashboard->panels as $panel)
                @if ($panel instanceof \App\Core\Engines\Dashboard\Series)
                    @php $peak = $panel->peak(); @endphp
                    <div data-boxed class="rounded-(--radius-card) border border-(--color-border)
                                           bg-(--color-surface-card) lg:col-span-2">
                        <h2 class="border-b border-(--color-border) px-4 py-3 text-xs font-semibold
                                   text-(--color-ink-muted)">{{ $panel->label }}</h2>

                        <div class="flex items-end gap-4 px-4 pt-6 pb-2" style="height: var(--spacing-chart)">
                            @foreach ($panel->points as $point)
                                <div class="flex flex-1 items-end justify-center gap-1" style="height:100%">
                                    {{-- ⭐ বারের মাথায় অঙ্ক, থাকলে — মজুদের টাকার চার্ট (মালিক, ১ অক্টোবর ২০২৬); মাউস রাখলে পুরোটা --}}
                                    @foreach ([['first', 'bg-(--color-brand-500)', $panel->firstLabel], ['second', 'bg-(--color-brand-700)/25', $panel->secondLabel]] as [$side, $fill, $name])
                                        <div class="flex h-full w-1/2 flex-col items-center justify-end">
                                            @isset($point[$side.'Note'])
                                                <span class="mb-0.5 whitespace-nowrap text-2xs leading-none tabular-nums text-(--color-ink-muted)">{{ $point[$side.'Note'] }}</span>
                                            @endisset
                                            <div class="w-full rounded-t {{ $fill }}"
                                                 style="height:{{ max(2, (int) round((float) $point[$side] / $peak * 100)) }}%"
                                                 title="{{ $name }}: {{ $point[$side.'Title'] ?? $point[$side] }}"></div>
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>

                        <div class="flex gap-4 px-4 pb-2">
                            @foreach ($panel->points as $point)
                                <div class="min-w-0 flex-1 truncate text-center text-2xs text-(--color-ink-muted)">{{ $point['label'] }}</div>
                            @endforeach
                        </div>

                        <div class="flex items-center gap-4 border-t border-(--color-border) px-4 py-2
                                    text-2xs text-(--color-ink-muted)">
                            <span class="flex items-center gap-1.5">
                                <span class="inline-block size-2.5 rounded-sm bg-(--color-brand-500)"></span>
                                {{ $panel->firstLabel }}
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span class="inline-block size-2.5 rounded-sm bg-(--color-brand-700)/25"></span>
                                {{ $panel->secondLabel }}
                            </span>
                        </div>
                    </div>
                @else
                    @php $total = $panel->total(); @endphp
                    <div data-boxed class="rounded-(--radius-card) border border-(--color-border)
                                           bg-(--color-surface-card)">
                        <h2 class="border-b border-(--color-border) px-4 py-3 text-xs font-semibold
                                   text-(--color-ink-muted)">{{ $panel->label }}</h2>

                        <div @class(['p-4', 'space-y-3' => ! $panel->dense, 'space-y-1 py-2' => $panel->dense])>
                            @foreach ($panel->parts as $part)
                                <div>
                                    <div @class(['flex items-baseline justify-between text-xs', 'mb-1' => ! $panel->dense, 'mb-0.5' => $panel->dense])>
                                        {{-- ⓘ ভাগে চাপলে তার তালিকা — যে ভাগ নিজের ঠিকানা দেয় (`href`; বাকি নিয়ন্ত্রণ, ১১ অক্টোবর ২০২৬) --}}
                                        @if (\App\Core\Support\OpenLink::of($part['href'] ?? '') !== '')
                                            <a href="{{ $part['href'] }}" class="text-(--color-brand-500) hover:underline">{{ $part['label'] }}</a>
                                        @else
                                            <span class="text-(--color-ink-muted)">{{ $part['label'] }}</span>
                                        @endif
                                        <span class="font-semibold tabular-nums">{{ $part['value'] }}</span>
                                    </div>
                                    <div @class(['overflow-hidden rounded-full bg-(--color-surface-hover)', 'h-2' => ! $panel->dense, 'h-1.5' => $panel->dense])>
                                        {{-- ⓘ সাজানো অঙ্ক ("১,২০,০০০") সংখ্যায় ফেরে — নইলে কমায় কেটে ১ হত ([[Breakdown::number()]]) --}}
                                        <div class="h-full bg-(--color-brand-500)"
                                             style="width:{{ min(100, max(0, (int) round(\App\Core\Engines\Dashboard\Breakdown::number($part['value']) / $total * 100))) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <p class="border-t border-(--color-border) px-4 py-2 text-2xs text-(--color-ink-muted)">
                            {{ $panel->hint }}
                        </p>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    {{-- ── করণীয় ──────────────────────────────────────────────────
         মডিউলের নিজের উইজেট থেকেই আসে, তাই হোম পর্দা আর এই পর্দা
         কোনোদিন দুই রকম বলবে না। --}}
    {{-- ⓘ নিজের সারিতে আঁকা ড্যাশবোর্ডে (কেবল sections) এটা নেই — নমুনার সমস্যা কেন্দ্র এর কাজ করে (মালিক, 10 নভেম্বর 2026 রাত) --}}
    @if ($dashboard->reminders !== [] && ! ($dashboard->stats === [] && $dashboard->panels === [] && $dashboard->sections !== []))
        <div data-boxed class="mb-3 overflow-hidden rounded-(--radius-card) border border-(--color-border)
                               bg-(--color-surface-card)">
            <h2 class="border-b border-(--color-border) px-4 py-3 text-xs font-semibold text-(--color-ink-muted)">
                {{ __('core.dashboard.needs_doing') }}
            </h2>
            <ul>
                @foreach (array_filter($dashboard->reminders, fn ($r) => \App\Core\Support\OpenLink::of($r->href) !== '') as $item)
                    <li class="border-b border-(--color-border) last:border-0">
                        <a href="{{ $item->href }}" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                            <span @class([
                                'min-w-8 rounded-full px-2 py-0.5 text-center text-xs font-bold tabular-nums',
                                'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)' => $item->tone === 'warn',
                                'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)' => $item->tone === 'bad',
                                'bg-(--color-surface-hover) text-(--color-ink-muted)' => ! in_array($item->tone, ['warn', 'bad'], true),
                            ])>{{ $item->value }}</span>
                            <span>{{ $item->label }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ── তালিকা ─────────────────────────────────────────────────── --}}
    @if (collect($dashboard->listings)->reject(fn ($l) => $l->hero)->isNotEmpty())
        <div class="grid gap-3 lg:grid-cols-2">
            @foreach (collect($dashboard->listings)->reject(fn ($l) => $l->hero) as $listing)
                <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                                       bg-(--color-surface-card)">
                    <h2 class="flex items-baseline gap-2 border-b border-(--color-border) px-4 py-3
                               text-xs font-semibold text-(--color-ink-muted)">
                        {{ $listing->label }}
                        @if (\App\Core\Support\OpenLink::of($listing->href) !== '')
                            <a href="{{ $listing->href }}"
                               class="ms-auto font-normal text-(--color-link)">{{ __('core.action.see_all') }}</a>
                        @endif
                    </h2>
                    <x-ui.table :empty="$listing->empty" :rows="$listing->rows" :columns="$listing->columns" />
                </div>
            @endforeach
        </div>
    @endif

    {{-- ⭐ মডিউলের নিজের অংশ — সবার নিচে (মালিক, ৯ নভেম্বর ২০২৬: অর্থের চলতি মূলধন); নতুন পাতার একই নিয়ম --}}
    @foreach ($dashboard->sections as $section)
        @if (($section['place'] ?? 'bottom') !== 'top' && (! isset($section['permission']) || auth()->user()?->can($section['permission'])))
            <div class="mt-6">@include($section['view'], value($section['data']))</div>
        @endif
    @endforeach

    {{-- ⭐ সমস্যা কেন্দ্র — পাতার একদম শেষে (মালিক, ১ ডিসেম্বর ২০২৬); উপরের সারির একই ঘর আর ফাঁক --}}
    @if ($problemSections !== [])
        <div data-problem-sections style="display: flex; flex-wrap: wrap; gap: 16px; align-items: stretch; margin-top: 16px">
            @foreach ($problemSections as $section)
                @include($section['view'], value($section['data']))
            @endforeach
        </div>
    @endif
</x-layouts.app>
