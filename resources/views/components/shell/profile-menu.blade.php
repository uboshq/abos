@props(['user' => null, 'company' => null, 'branch' => null])

{{--
    ⭐ ছবির মেনু — অ্যাপের বারের এক নিয়মে (ওয়েবের মান ধাপ ২, ২০ অক্টোবর ২০২৬; নকশা পাতা ৩: প্রোফাইল ও ছবি · কোম্পানি বদল · ভাষা ·
    রং · পূর্ণপর্দা · সেটিংস · বের হওয়া)। ⓘ বার থেকে যা উঠে এল (ভাষা, রং, পূর্ণপর্দা, কোম্পানি বদল) তা এখানে — Fiori-র
    "user actions" মেনু।
--}}
@php
    $theme = $user?->theme ?? 'light';
    $canSwitch = app(\App\Core\Services\ShellFacts::class)->canSwitch();
    $row = 'flex min-h-(--spacing-touch) w-full items-center gap-2 px-3 text-start text-sm transition-colors hover:bg-(--color-surface-hover)';
@endphp
{{-- ⓘ কোম্পানি-বদলের ঘটনা শুনে মেনু নিজেই বন্ধ হয় — CSP-Alpine এক হ্যান্ডলারে `;`-জোড়া দুই কাজ পড়ে না (csp-expressions.test.js) --}}
<div x-data="{ open: false }" class="relative" data-profile-menu @open-company-switcher.window="open = false">
    <button type="button"
            @click="open = !open"
            @keydown.escape.window="open = false"
            :aria-expanded="open"
            aria-haspopup="menu"
            aria-label="{{ __('core.profile.menu', ['name' => $user?->displayName()]) }}"
            class="ms-1 sm:ms-4 flex shrink-0 items-center gap-2 rounded-full"
            title="{{ $user?->displayName() }}">
        {{-- ⭐ ছবির বাঁয়ে উপরে নাম, নিচে পদবি — মালিক, ৬ নভেম্বর ২০২৬ ([[UserDesignation]]); সরু পর্দায় কেবল ছবি --}}
        @php
            $designation = \App\Core\Support\UserDesignation::of($user);
        @endphp
        <span class="hidden min-w-0 text-end leading-tight lg:block" data-profile-identity>
            {{-- ⭐ মালিক, ৭ নভেম্বর ২০২৬: "user er nam ro bold kore boro kore" — নাম বড় আর মোটা, পদবি নিচে ছোট --}}
            <span class="block max-w-56 truncate text-base font-bold text-(--color-topbar-ink)" data-profile-name>{{ $user?->displayName() }}</span>
            @if ($designation)
                <span class="block max-w-48 truncate text-xs" style="color: var(--color-brand-gold-bright)">{{ $designation }}</span>
            @endif
        </span>
        <x-ui.avatar :user="$user" />
    </button>

    <div x-show="open"
         x-cloak
         @click.outside="open = false"
         role="menu"
         class="pops-onto-page absolute end-0 top-full z-40 mt-1 w-72 rounded-(--radius-field) border
                border-(--color-border) bg-(--color-surface-card) py-1 shadow-(--shadow-overlay)">

        <div class="flex items-center gap-2 border-b border-(--color-border) px-3 py-2">
            <x-ui.avatar :user="$user" size="sm" />
            <span class="min-w-0">
                <span class="block truncate text-sm font-medium text-(--color-ink)">{{ $user?->displayName() }}</span>
                <span class="block truncate text-2xs text-(--color-ink-muted)">{{ $user?->email }}</span>
            </span>
        </div>

        {{-- ছবি ও নাম বদলানোর জায়গা এখানে নয়, প্রোফাইল পাতায়: মেনুর
             ভেতরে আপলোড বসালে সেটিং দুই জায়গায় ভাগ হয়ে যায়। --}}
        {{-- ⭐ ২০ নভেম্বর ২০২৬: মলাটের "আমার প্রোফাইল"-এ খোলে (প্রোফাইলের নমুনা গ, মালিকের "ok"); তথ্য বদলানো সেখানকার
             "প্রোফাইল ঠিক করুন" দিয়ে পুরনো পাতায়। ⓘ কেবল ঠিকানা বদল — লেখা, চিহ্ন, জায়গা যেমন ছিল (কোনো রূপের একটা পিক্সেলও নয়) --}}
        <a href="{{ \Illuminate\Support\Facades\Route::has('me.profile') ? route('me.profile') : route('profile') }}" role="menuitem" class="{{ $row }}">
            <x-ui.icon name="person" :size="16" />
            {{ __('core.profile.title') }}
        </a>

        {{-- ⓘ প্ল্যাটফর্ম ম্যানেজমেন্ট এখন নিজের মডিউল, রেল আর ⊞-তে — প্রোফাইল মেনুতে নয় (মালিক, ১৫ ডিসেম্বর ২০২৬; [[app/Modules/Platform/module.php]]) --}}

        {{-- ⭐ আমার সাবস্ক্রিপশন — ভাড়ার ইনস্টলে কোম্পানির প্রশাসক (প্ল্যাটফর্ম পরিকল্পনা ১৩ ডিসেম্বর ২০২৬) --}}
        @if (\App\Core\Platform\PlatformRole::enabled() && auth()->user()?->can('system_admin.settings.manage'))
            <a href="{{ route('platform.subscription') }}" role="menuitem" class="{{ $row }}" data-my-subscription>
                <x-ui.icon name="receipt" :size="16" />
                {{ __('platform.my_subscription') }}
            </a>
        @endif

        {{-- ⭐ সংযোগ — API চাবি, webhook, SCIM, সাপোর্টের দেখার অনুমতি; কেবল কোম্পানির সুপার অ্যাডমিন (১৬ ডিসেম্বর ২০২৬) --}}
        @if (\App\Core\Platform\PlatformRole::enabled() && auth()->user() && app(\App\Core\Services\Ownership::class)->isOwnerIn(auth()->user(), (int) \App\Core\Support\CompanyContext::id()))
            <a href="{{ route('platform.int.index') }}" role="menuitem" class="{{ $row }}" data-integrations>
                <x-ui.icon name="globe" :size="16" />
                {{ __('platform.int.title') }}
            </a>
        @endif

        {{-- ⭐ আমার মেইল ↗ — নিজের ট্যাবে (মেইল মডিউল, নমুনা v4 পর্দা ১) --}}
        @if (\Illuminate\Support\Facades\Route::has('mail.index') && auth()->user()?->can('mail.use'))
            <a href="{{ route('mail.index', ['counter' => 1]) }}" target="abos-mail" role="menuitem" class="{{ $row }}" data-my-mail>
                <x-ui.icon name="mail" :size="16" :drawn="true" />
                {{ __('mail::field.x_my_mail') }} ↗
            </a>
        @endif

        {{-- কোম্পানি বা শাখা বদল — বারের "কোম্পানি · শাখা ▾"-টাই খোলে, দ্বিতীয় কোনো তালিকা নয় --}}
        @if ($canSwitch)
            <button type="button" role="menuitem" class="{{ $row }}" data-menu-company
                    @click="$dispatch('open-company-switcher')">
                <x-ui.icon name="building" :size="16" />
                {{ __('core.company.switch') }}
            </button>
        @endif

        {{-- ভাষা — দুইটাই দেখা যায়, চলতিটা চিহ্নিত; চাপলে সেটাতেই যায় --}}
        <form method="POST" action="{{ route('locale.switch') }}" class="flex min-h-(--spacing-touch) items-center gap-2 px-3 text-sm" data-menu-language>
            @csrf
            <x-ui.icon name="globe" :size="16" />
            <span>{{ __('core.profile.language') }}:</span>
            @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $name)
                <button type="submit" name="locale" value="{{ $code }}" role="menuitemradio"
                        aria-checked="{{ app()->getLocale() === $code ? 'true' : 'false' }}"
                        @class(['rounded-(--radius-field) px-1.5 hover:bg-(--color-surface-hover)', 'font-semibold underline' => app()->getLocale() === $code])>{{ $name }}</button>
            @endforeach
        </form>

        {{-- ⭐ রূপ — এক চাপে বদল, চলতিটা চিহ্নিত; "আরও রূপ…" চেহারার পাতায় (মালিক, ১৬ ডিসেম্বর ২০২৬, NEXUS-এর মেনুর মতো) --}}
        @php $currentLook = \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen($user?->ui)); @endphp
        <form method="POST" action="{{ route('appearance.save') }}" class="border-y border-(--color-border) px-3 py-2 text-sm" data-menu-look>
            @csrf
            <input type="hidden" name="look_only" value="1">
            <span class="flex items-center gap-2">
                <x-ui.icon name="palette" :size="16" />
                <span>{{ __('core.appearance.look_row') }}</span>
            </span>
            <span class="mt-1 flex flex-wrap gap-1 ps-6">
                @foreach (\App\Core\Support\Ui::offeredInAppearanceOrder() as $lookKey => $lookInfo)
                    <button type="submit" name="ui" value="{{ $lookKey }}" role="menuitemradio"
                            aria-checked="{{ $currentLook === $lookKey ? 'true' : 'false' }}"
                            @class(['rounded-(--radius-field) px-2 py-0.5 hover:bg-(--color-surface-hover)',
                                    'bg-(--color-surface-hover) font-semibold underline' => $currentLook === $lookKey])>{{ __($lookInfo['label']) }}</button>
                @endforeach
                <a href="{{ route('appearance') }}" role="menuitem" class="rounded-(--radius-field) px-2 py-0.5 text-(--color-link) hover:bg-(--color-surface-hover)">{{ __('core.appearance.more_looks') }}</a>
            </span>
        </form>

        {{-- রং — ফোনের মতো (যন্ত্রের পছন্দ), আলো, অন্ধকার — অ্যাপের একই তিনটা --}}
        <form method="POST" action="{{ route('theme.switch') }}" class="flex min-h-(--spacing-touch) flex-wrap items-center gap-x-2 px-3 text-sm" data-menu-theme>
            @csrf
            <x-ui.icon name="palette" :size="16" />
            <span>{{ __('core.appearance.colour') }}:</span>
            @foreach (['system', 'light', 'dark'] as $mode)
                <button type="submit" name="theme" value="{{ $mode }}" role="menuitemradio"
                        aria-checked="{{ $theme === $mode ? 'true' : 'false' }}"
                        @class(['rounded-(--radius-field) px-1.5 hover:bg-(--color-surface-hover)', 'font-semibold underline' => $theme === $mode])>{{ __('core.appearance.'.$mode) }}</button>
            @endforeach
        </form>

        {{-- ⭐ লিকুইড গ্লাসে কাচের নিয়ন্ত্রণ — ছবি আর কাচ (মালিক, ২ ডিসেম্বর ২০২৬; [[shell/glass-controls]]) --}}
        @if (\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen($user?->ui)) === 'glass')
            <x-shell.glass-controls />
        @endif

        {{-- ⭐ Material রূপে রঙের ধাঁচ — বেগুনি ডিফল্ট, Google নীল, সবুজ … (মালিক, ৩ ডিসেম্বর ২০২৬; [[shell/material-colors]]) --}}
        @if (\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen($user?->ui)) === 'material')
            <x-shell.material-colors />
        @endif

        {{-- পূর্ণপর্দা — বারের বোতামের একই যন্ত্র ([[fullscreenToggle]]) --}}
        <button type="button" role="menuitem" class="{{ $row }}" data-menu-fullscreen
                x-data="fullscreenToggle" x-init="sync()" @fullscreenchange.document="sync()" @click="toggle()">
            <x-ui.icon name="fullscreen" :size="16" />
            <span x-text="full ? '{{ __('core.action.exit_fullscreen') }}' : '{{ __('core.action.fullscreen') }}'">{{ __('core.action.fullscreen') }}</span>
        </button>

        <a href="{{ route('appearance') }}" role="menuitem"
           class="flex min-h-(--spacing-touch) items-center gap-2 px-3 text-sm
                  transition-colors hover:bg-(--color-surface-hover)">
            <x-ui.icon name="settings" :size="16" />
            {{ __('core.appearance.title') }}
        </a>

        {{-- ⭐ রিপোর্ট সেন্টার — সব মডিউলের রিপোর্ট আর নিজের প্রিয়, এক পাতায় (রিপোর্ট সেন্টার ধাপ ১, ২ অক্টোবর ২০২৬)।
             ⓘ এখানে, কারণ প্রোফাইলের মেনু দশটা রূপেই আছে আর ফোনেও; সারিগুলো প্রতিটা নিজের চাবিতে ছাঁকা। --}}
        <a href="{{ route('reports.center') }}" role="menuitem" data-report-center
           class="flex min-h-(--spacing-touch) items-center gap-2 px-3 text-sm
                  transition-colors hover:bg-(--color-surface-hover)">
            <x-ui.icon name="reports" :size="16" />
            {{ __('report_center.open') }}
        </a>

        {{--
            কোথায় কোথায় লগইন আছি।

            ── কেন এখানে, মেনুর ভেতরে নয় ────────────────────────────────
            "আমি কোথায় কোথায় লগইন আছি" প্রতিটা ব্যবহারকারীর নিজের প্রশ্ন,
            প্রশাসনিক নয় — চেহারা বা প্রোফাইলের মতোই। মডিউলের মেনুতে
            রাখলে সেটার একটা অনুমতি লাগত, আর যাঁর সবচেয়ে বেশি দরকার —
            যে কর্মী কাউন্টারে লগইন রেখে এসেছেন — তিনিই পৌঁছাতে পারতেন না।

            লগ-আউটের ঠিক উপরে, কারণ প্রশ্ন দুইটা পাশাপাশি: "এখান থেকে
            বেরোব" আর "বাকি জায়গাগুলো থেকেও বেরোব"।
        --}}
        {{-- দুই ধাপের লগইন — নিজের অ্যাকাউন্টের তালা, নিজের সিদ্ধান্ত --}}
        <a href="{{ route('mfa') }}" role="menuitem"
           class="flex min-h-(--spacing-touch) items-center gap-2 px-3 text-sm
                  transition-colors hover:bg-(--color-surface-hover)">
            <x-ui.icon name="lock" :size="16" />
            {{ __('auth.mfa_title') }}
        </a>

        <a href="{{ route('governance.session.index') }}" role="menuitem"
           class="flex min-h-(--spacing-touch) items-center gap-2 px-3 text-sm
                  transition-colors hover:bg-(--color-surface-hover)">
            <x-ui.icon name="lock" :size="16" />
            {{ __('governance::menu.my_sessions') }}
        </a>

        {{-- ⭐ সংস্করণ আর "নতুন কী এল" — ফুটার থেকে এখানে (মালিক, ৬ নভেম্বর ২০২৬: সংস্করণ লগইন পাতায়, ফুটারে কেবল ©);
             ⓘ দরজাটা হারায়নি, জায়গা বদলেছে ([[App\Core\Support\Release]]) --}}
        <a href="{{ route('release.notes') }}" role="menuitem" data-release
           class="flex min-h-(--spacing-touch) items-center gap-2 px-3 text-sm transition-colors hover:bg-(--color-surface-hover)">
            <x-ui.icon name="star" :size="16" />
            <span>{{ __('core.release.whats_new') }}</span>
            <span class="tabular-nums ms-auto text-xs text-(--color-ink-muted)">{{ \App\Core\Support\Release::label() }}</span>
        </a>

        <form method="POST" action="{{ route('logout') }}" class="border-t border-(--color-border)">
            @csrf
            <button type="submit" role="menuitem"
                    class="flex min-h-(--spacing-touch) w-full items-center px-3 text-start text-sm
                           text-(--color-danger) transition-colors hover:bg-(--color-surface-hover)">
                {{ __('core.action.logout') }}
            </button>
        </form>

        {{-- ⭐ Material আর Liquid Glass-এ নিচের বার নেই (Google/Apple-এর অ্যাপে পাতার নিচে বার থাকে না) — পরিচয় আর স্বত্বের লাইন
             তাই এখানে, প্রোফাইল মেনুর একদম নিচে ছোট লেখায়, Google-এর অ্যাকাউন্ট মেনুর মতো (মালিক, ৩ ডিসেম্বর ২০২৬: "ওকে, এরকম করেই") --}}
        @if (in_array(\App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen($user?->ui)), ['material', 'glass'], true))
            <p class="border-t border-(--color-border) px-3 py-2 text-2xs text-(--color-ink-muted)" data-menu-legal>
                Powered by <b class="font-semibold">UNIVER BANGLADESH</b><br>© {{ now()->year }} {{ __('core.brand.rights') }}
            </p>
        @endif
    </div>
</div>
