{{--
    F&O — Microsoft Dynamics 365 Finance and Operations-এর নিজের খোলস (২০২৫-এর নেভি)।

    ⭐ মালিক, ২৭ নভেম্বর ২০২৬: "Dynamics 365 gets a SECOND look"; ৩০ নভেম্বর: "অরিজিনালে যা যা আছে 100% তাই তাই নেবা"।
    মাপ: `E:\NEXUS ERP\design-references\looks\d365-finance-operations\CHECKLIST.md` (সারির নম্বর পাশে)।

    F&O-র চেনা অংশ: ৪৮px নেভি বার (ওয়াফল + পণ্যের নাম, মাঝে সবসময় খোলা খোঁজা, ডানে কোম্পানির চিপ), বাঁয়ে ৪৮px আইকন-রেল
    (≡ · হোম · প্রিয় · সাম্প্রতিক · ওয়ার্কস্পেস · মডিউল) — ≡ চাপলে পুরো মেনু পাতার উপরে খোলে, আবার চাপলে বন্ধ।
--}}

@if ($region === 'topbar-start')
    {{-- #2 ওয়াফল — ৯ ফোঁটা, ছোট প্যানেলে মডিউলের তালিকা --}}
    <div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false">
        <button type="button" data-waffle data-fno-waffle
                @click="open = ! open"
                @keydown.escape.window="open = false"
                :aria-expanded="open ? 'true' : 'false'"
                class="fno-waffle"
                aria-label="{{ __('core.ui.launcher') }}">
            <span class="grid grid-cols-3 gap-[3px]" aria-hidden="true">
                @for ($i = 0; $i < 9; $i++)
                    <span class="fno-dot"></span>
                @endfor
            </span>
        </button>

        <div x-show="open" x-cloak x-transition.opacity.duration.100ms
             class="pops-onto-page absolute start-0 top-full z-50 w-80 border border-(--color-border) bg-(--color-surface-card) p-2 shadow-lg">
            <p class="px-2 pb-2 text-xs font-semibold text-(--color-ink-muted)">{{ __('core.ui.launcher') }}</p>
            <div class="grid max-h-[60vh] grid-cols-2 gap-1 overflow-y-auto">
                @foreach ($menu as $module)
                    @php $first = collect($module['groups'])->flatten(1)->firstWhere('url', '!==', null); @endphp
                    <a @if ($first) href="{{ $first['url'] }}" @endif
                       class="flex items-center gap-2 px-2 py-2 text-sm text-(--color-ink) hover:bg-(--color-surface-hover)">
                        <x-ui.icon :name="$module['icon']" :size="18" drawn class="shrink-0 text-(--color-link)" />
                        <span class="truncate">{{ $module['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    {{-- #2 পণ্যের নাম — সাদা লেখা ১৬px মোটা; ⛔ অন্য কোম্পানির নাম নয়, কেবল ABOS --}}
    <a href="{{ route('dashboard') }}" data-fno-brand title="ABOS" class="fno-brand" translate="no">ABOS</a>

    {{-- #5 ডান কোণের ⚙ আর ? — markup এখানে, CSS-এর `order` বারের ডানে বসায় --}}
    <a href="{{ route('appearance') }}" data-fno-settings class="fno-appbar-icon"
       title="{{ __('dynamic.settings') }}" aria-label="{{ __('dynamic.settings') }}">
        <x-ui.icon name="settings" :size="20" />
    </a>
    @if (\Illuminate\Support\Facades\Route::has('release.notes'))
        <a href="{{ route('release.notes') }}" data-fno-help class="fno-appbar-icon" data-no-prefetch
           title="{{ __('dynamic.help') }}" aria-label="{{ __('dynamic.help') }}">
            <span aria-hidden="true" class="fno-q">?</span>
        </a>
    @endif

    {{-- ⓘ FactBox আর ফাস্ট-ট্যাবের মাথার শব্দ অনুবাদ থেকে — CSS কেবল জায়গা দেখায় (fno-look.css) --}}
    <style @nonce>
        :root[data-ui='fno'] {
            --fno-t-related: {!! json_encode(__('fno.related'), JSON_UNESCAPED_UNICODE) !!};
            --fno-t-header: {!! json_encode(__('fno.header'), JSON_UNESCAPED_UNICODE) !!};
            --fno-t-lines: {!! json_encode(__('fno.lines'), JSON_UNESCAPED_UNICODE) !!};
            --fno-t-stats: {!! json_encode(__('fno.statistics'), JSON_UNESCAPED_UNICODE) !!};
        }
    </style>
@endif


@if ($region === 'above-all')
    {{--
        #7 আইকন-রেল — ৪৮px, #f3f2f1, ডানে ১px #bebbb8।

        ⓘ ≡ (আর প্রিয় · সাম্প্রতিক · ওয়ার্কস্পেস · মডিউল) মেনুর প্যানেল খোলে — F&O-র navigation pane-এর মতো পাতার উপরে ভেসে।
        খোলা/বন্ধ একটা লুকানো checkbox-এ, CSS `:has()` দিয়ে — জাভাস্ক্রিপ্ট ছাড়া, আর অন্য রূপের সাইডবারের মনে-রাখা অবস্থায় হাত না দিয়ে।
    --}}
    <input type="checkbox" id="fno-nav" class="sr-only" data-fno-nav-switch aria-label="{{ __('dynamic.all_menus') }}">
    <nav data-fno-rail aria-label="{{ __('dynamic.all_menus') }}" class="fno-rail">
        <label for="fno-nav" class="fno-rail-btn" title="{{ __('dynamic.all_menus') }}">
            <x-ui.icon name="list" :size="20" />
            <span class="sr-only">{{ __('dynamic.all_menus') }}</span>
        </label>
        <a href="{{ route('dashboard') }}" class="fno-rail-btn" title="{{ __('fno.home') }}" aria-label="{{ __('fno.home') }}">
            <x-ui.icon name="home" :size="20" />
        </a>
        <label for="fno-nav" class="fno-rail-btn" title="{{ __('fno.favourites') }}">
            <x-ui.icon name="star" :size="20" />
            <span class="sr-only">{{ __('fno.favourites') }}</span>
        </label>
        <label for="fno-nav" class="fno-rail-btn" title="{{ __('fno.recent') }}">
            <x-ui.icon name="clock" :size="20" />
            <span class="sr-only">{{ __('fno.recent') }}</span>
        </label>
        <a href="{{ route('dashboard') }}" class="fno-rail-btn" title="{{ __('fno.workspaces') }}" aria-label="{{ __('fno.workspaces') }}">
            <x-ui.icon name="grid" :size="20" />
        </a>
        <label for="fno-nav" class="fno-rail-btn" title="{{ __('fno.modules') }}">
            <x-ui.icon name="list" :size="20" />
            <span class="sr-only">{{ __('fno.modules') }}</span>
        </label>
    </nav>
    {{-- ⓘ খোলা মেনুর পেছনের পর্দা — চাপলে বন্ধ --}}
    <label for="fno-nav" data-fno-scrim class="fno-scrim" aria-hidden="true"></label>
    {{-- ⭐ F&O-র নিজের navigation pane — ABOS-এর মডিউলের প্যানেল নয় (১ ডিসেম্বর ২০২৬; MODULES.md) --}}
    @include('components.shell.fno.navpane', ['menu' => $menu])
@endif
