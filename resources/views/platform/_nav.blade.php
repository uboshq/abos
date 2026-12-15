{{--
    ⭐ প্ল্যাটফর্মের উপরের মেনু — মালিক, ১৬ ডিসেম্বর ২০২৬: "বা পাশে মেনু বার যখন ওপেন থাকবে তখন উপর দিয়ে হবে না … হাইড করা
    থাকবে তখন উপর দিয়ে আসে … কয়েকটা গ্রুপে ভাগ করা"।
    ⓘ বাঁয়ের মেনুর একই ছয় ভাগ ([[app/Modules/Platform/module.php]] `panel_sections`) — প্রতিটা ভাগ একটা বোতাম, চাপলে নিচে তার পাতাগুলো।
    ⓘ দেখা যায় কেবল বাঁয়ের মেনু গুটানো/লুকানো থাকলে (`$store.sidebar.rail`, ফোনে `phone`); খোলা থাকলে একই জিনিস দুই জায়গায় নয়।
--}}
@php
    $platformGroups = [
        ['home', 'dashboard', [['platform.dashboard', __('platform.dashboard'), 'dashboard']]],
        ['companies', 'building', [
            ['platform.index', __('platform.companies'), 'building'],
            ['platform.company.create', __('platform.new_company'), 'plus'],
            ['platform.subscriptions.index', __('platform.subs.title'), 'refresh'],
            ['platform.plan.index', __('platform.plans'), 'card'],
            ['platform.features.index', __('platform.feat.title'), 'grid'],
            ['platform.catalog.index', __('platform.catalog'), 'book'],
        ]],
        ['money', 'wallet', [
            ['platform.billing.index', __('platform.bill.title'), 'receipt'],
            ['platform.coupons.index', __('platform.coupon.title'), 'card'],
        ]],
        ['support', 'chat', [
            ['platform.tickets.index', __('platform.ticket.title'), 'chat'],
            ['platform.announcements.index', __('platform.ann.title'), 'megaphone'],
        ]],
        ['control', 'lock', [
            ['platform.staff.index', __('platform.staff'), 'people'],
            ['platform.approvals.index', __('platform.two.title'), 'check-circle'],
            ['platform.activity.index', __('platform.activity.title'), 'clock'],
            ['platform.legal.index', __('platform.legal.title'), 'book'],
        ]],
        ['reports', 'reports', [
            ['platform.reports', __('platform.rep.title'), 'reports'],
            ['platform.health', __('platform.health.title'), 'dashboard'],
        ]],
        ['settings', 'settings', [
            ['platform.settings.edit', __('platform.settings.title'), 'edit'],
            ['system_admin.look.index', __('core.look.title'), 'palette'],
            ['backup.index', __('backup::menu.backups'), 'download'],
        ]],
    ];
@endphp
<nav data-platform-nav x-data x-cloak x-show="$store.sidebar.rail || $store.sidebar.phone"
     class="mb-4 flex flex-wrap items-center gap-1 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-1.5 shadow-sm"
     aria-label="{{ __('platform.title') }}">
    @foreach ($platformGroups as [$key, $icon, $items])
        @php
            $items = array_values(array_filter($items, fn ($it) => \Illuminate\Support\Facades\Route::has($it[0])));
            $here = collect($items)->contains(fn ($it) => request()->routeIs($it[0]));
        @endphp
        @continue($items === [])
        @if (count($items) === 1)
            <a href="{{ route($items[0][0]) }}" @if ($here) aria-current="page" @endif
               @class(['inline-flex h-9 items-center gap-2 rounded-(--radius-field) px-3 text-sm transition-colors',
                       'bg-(--color-brand-600) font-semibold text-white' => $here,
                       'text-(--color-ink) hover:bg-(--color-surface-muted)' => ! $here])>
                <x-ui.icon :name="$icon" :size="16" />{{ $items[0][1] }}</a>
        @else
            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                <button type="button" @click="open = ! open" :aria-expanded="open" aria-haspopup="true"
                        @class(['inline-flex h-9 items-center gap-2 rounded-(--radius-field) px-3 text-sm transition-colors',
                                'bg-(--color-brand-50) font-semibold text-(--color-brand-700) ring-1 ring-(--color-brand-200)' => $here,
                                'text-(--color-ink) hover:bg-(--color-surface-muted)' => ! $here])>
                    <x-ui.icon :name="$icon" :size="16" />{{ __('platform::menu.section_'.$key) }}
                    <span aria-hidden="true" class="text-xs opacity-60">▾</span>
                </button>
                <div x-show="open" x-transition.opacity.duration.120ms
                     class="absolute start-0 top-full z-40 mt-1.5 w-64 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-1.5 shadow-lg" role="menu">
                    <p class="px-2.5 pt-1 pb-1.5 text-[11px] font-semibold tracking-wide text-(--color-ink-muted) uppercase">{{ __('platform::menu.section_'.$key) }}</p>
                    @foreach ($items as [$routeName, $label, $itemIcon])
                        @php $on = request()->routeIs($routeName); @endphp
                        <a href="{{ route($routeName) }}" role="menuitem" @if ($on) aria-current="page" @endif
                           @class(['flex items-center gap-2.5 rounded-(--radius-field) px-2.5 py-2 text-sm',
                                   'bg-(--color-brand-50) font-semibold text-(--color-brand-700)' => $on,
                                   'text-(--color-ink) hover:bg-(--color-surface-muted)' => ! $on])>
                            <span @class(['grid size-7 place-items-center rounded-md', 'bg-(--color-brand-600) text-white' => $on, 'bg-(--color-surface-muted) text-(--color-ink-muted)' => ! $on])><x-ui.icon :name="$itemIcon" :size="15" /></span>
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach
</nav>
@if (session('saved'))
    <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
@endif
@if (session('invite'))
    <div role="status" data-platform-invite class="mb-4 rounded-(--radius-field) border border-(--color-border) bg-(--color-badge-info-bg) px-3 py-2 text-sm text-(--color-badge-info-ink)">
        <p class="font-medium">{{ __('platform.invite_title') }}</p>
        <input type="text" readonly value="{{ session('invite') }}" aria-label="{{ __('platform.invite_title') }}"
               class="mt-2 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 font-mono text-xs">
    </div>
@endif
@if ($errors->any())
    <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">
        <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
