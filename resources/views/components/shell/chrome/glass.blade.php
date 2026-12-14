@props(['menu' => [], 'region'])

{{-- ⭐ লিকুইড গ্লাস — পুরো পর্দার পিছনের ছবি আর কাচের বাঁকানো আলো (SVG লেন্স); মালিক, ২ ডিসেম্বর ২০২৬ ([[glass-look.css]]).
     ⓘ ছবি শুরুতে "বেগুনি (iPhone)"; হালকা ছবিতে (`light`) লেখা কালো হয় — iOS-এর মতো। --}}
{{-- ⭐ সাইডবার (মালিক "ঠিক আছে … কনফার্ম", ৫ ডিসেম্বর ২০২৬; নমুনা "লিকুইড-গ্লাস-সাইডবার-নমুনা (৫ ডিসেম্বর ২০২৬).html"; Apple HIG
     Sidebars + Pop-up buttons + Menus): একটাই ভাসমান কাচের সাইডবার —
     · মাথায় চলতি মডিউল: রঙিন টাইলে চিহ্ন, নাম, ডানে ⌃⌄ (pop-up বোতাম); চাপলে কাচের মেনুতে সব মডিউল ঠিক নিচে, বাছা মডিউলের বাঁয়ে ✓।
     · তার নিচে কেবল চলতি মডিউলের পাতা, আইকনসহ, দলের নাম ছোট মাথায়। নিচে কোনো মডিউল-বাছাই নেই। স্ক্রলবার নেই, চাকায় স্ক্রল।
     · ☰ চাপলে সাইডবার আগের মতোই পুরো সরে যায় (Apple "Hide Sidebar"; সরু ফালি মালিক আগেই বাদ দিয়েছেন)।
     · খোলা/বন্ধ = ABOS Smart-এর একই `modulePicker` ([[module-picker.js]], CSP-নিরাপদ)।
     ⓘ অন্য রূপের মেনু ([[shell.sidebar]]) এই রূপে CSS-এ লুকায়, ছোঁয়া হয় না।
     ⛔ এক-লাইনের php-নির্দেশ নয় — এই ফাইলে php-ব্লক আছে ([[blade-inline-php-swallowed-3-dec]])। --}}
@if ($region === 'rail-head')
    @php
        $glassRoute = (string) (request()->route()?->getName() ?? '');
        // ⭐ Apple HIG Sidebars: প্রতিটা সারিতে পরিচিত রেখার চিহ্ন — Material-এর রেলের একই চাবি ([[shell.chrome.material]])
        $glassModuleIcon = [
            'master_data' => 'database', 'accounts' => 'calculator', 'finance' => 'landmark', 'fixed_assets' => 'building-2',
            'sales' => 'shopping-cart', 'customer' => 'users', 'credit_control' => 'scale', 'promotion' => 'gift',
            'purchase' => 'shopping-bag', 'supplier' => 'truck', 'inventory' => 'warehouse', 'approval' => 'badge-check',
            'assistant' => 'sparkles', 'copilot' => 'sparkles', 'messaging' => 'messages-square', 'mail' => 'messages-square',
            'notification' => 'bell', 'hr' => 'briefcase', 'documents' => 'file-text', 'executive' => 'chart-line',
            'governance' => 'shield-check', 'sales_intel' => 'trending-up', 'restaurant' => 'utensils', 'backup' => 'archive', 'platform' => 'globe',
            'reports' => 'chart-bar', 'system' => 'settings', 'system_admin' => 'settings', 'admin' => 'settings',
        ];

        // ⓘ প্রতিটা মডিউল: প্রথম খোলা পাতা, সাজানো সারি, "এখানে কি না" — খোলা পাতা নেই এমন মডিউল তালিকায় নেই
        $glassAll = [];
        foreach (app(\App\Core\Services\MenuBuilder::class)->arranged($menu ?? [], auth()->user()) as $glassModule) {
            $glassRows = collect($glassModule['groups'] ?? [])->flatten(1)->values()->all();
            $glassFirst = collect($glassRows)->firstWhere('url', '!==', null);
            if ($glassFirst === null) {
                continue;
            }
            $glassRows = \App\Core\Navigation\MenuLook::arrange((string) $glassModule['code'], $glassRows);
            $glassAll[] = [
                'code' => (string) $glassModule['code'],
                'label' => (string) $glassModule['label'],
                'section' => $glassModule['section'] ?? null,
                'url' => $glassFirst['url'],
                'rows' => $glassRows,
                'icon' => $glassModuleIcon[$glassModule['code']] ?? 'layout-dashboard',
                'here' => collect($glassRows)->contains(fn ($r) => (bool) ($r['active'] ?? false))
                    || str_starts_with($glassRoute, $glassModule['code'].'.'),
            ];
        }

        // ⓘ চলতি মডিউল — চালু পাতার মডিউল; ড্যাশবোর্ডে প্রথম কাজের মডিউল (ABOS Smart-এর একই নিয়ম, [[chrome/rose.blade.php]])
        $glassCur = collect($glassAll)->firstWhere('here', true)
            ?? collect($glassAll)->first(fn ($m) => ! in_array($m['section'], ['top', 'system'], true))
            ?? ($glassAll[0] ?? null);
        $glassLooks = $glassCur ? \App\Core\Navigation\MenuLook::forRows($glassCur['code'], $glassCur['rows']) : [];
    @endphp
    {{-- ⓘ ট্যাবলেট (৭৬৮–১০২৩): পাতা খোলে বন্ধ অবস্থায়, ☰-এ পাতার উপরে ভাসে, বাইরে চাপলে বা Esc-এ বন্ধ ([[sidebar-state.js]] foldForTablet) --}}
    <nav data-glass-nav aria-label="{{ __('core.a11y.main_navigation') }}"
         x-data x-init="$store.sidebar.foldForTablet()" @click.outside="$store.sidebar.closeTabletOutside($event)"
         @keydown.escape.window="$store.sidebar.closeTabletOutside()">
        @if ($glassCur)
            <div x-data="modulePicker" data-glass-switch data-save="{{ route('rail.layout') }}"
                 @keydown.escape.window="close()" @click.outside="away()">
                <button type="button" data-glass-now @click="toggle()" :aria-expanded="openFlag" aria-controls="glass-modmenu"
                        aria-label="{{ $glassCur['label'] }} — {{ __('core.ui.material_pick') }}" title="{{ __('core.ui.material_pick') }}">
                    <span data-glass-tile aria-hidden="true">@if (in_array($glassCur['code'], ['assistant', 'copilot'], true))<x-ui.ai-mark :size="22" class="cq-rail" />@else<x-ui.licon :name="$glassCur['icon']" :size="22" />@endif</span>
                    <span data-glass-now-text>
                        <span data-glass-now-cap>{{ __('core.ui.material_current') }}</span>
                        <span data-glass-now-name>{{ $glassCur['label'] }}</span>
                    </span>
                    <span data-glass-updown aria-hidden="true"><x-ui.licon name="chevrons-up-down" :size="16" /></span>
                </button>

                <div id="glass-modmenu" data-glass-modmenu x-show="open" x-cloak>
                    <p data-glass-modmenu-head>{{ __('core.ui.material_pick') }}</p>
                    <ol data-picker-rows>
                        @foreach ($glassAll as $glassItem)
                            <li data-picker-row="{{ $glassItem['code'] }}" data-pinned="0">
                                <a href="{{ $glassItem['url'] }}" data-picker-link @click="follow($event)"
                                   @if ($glassItem['code'] === $glassCur['code']) aria-current="true" @endif>
                                    <span data-glass-check aria-hidden="true">@if ($glassItem['code'] === $glassCur['code'])<x-ui.licon name="check" :size="15" />@endif</span>
                                    <span data-glass-micon aria-hidden="true"><x-ui.licon :name="$glassItem['icon']" :size="17" /></span>
                                    <span data-glass-modmenu-name>{{ $glassItem['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>

            <div data-glass-items>
                @foreach ($glassCur['rows'] as $glassRow)
                    {{-- ⛔ এক-লাইনের php(...) নয় — এই ফাইলে পরে php…endphp ব্লক আছে (demo ৩ ডিসেম্বর: Glass-এর সব পাতা 500)। --}}
                    @php
                        $glassLook = $glassLooks[$loop->index] ?? [];
                        $glassIcon = $glassLook['icon'] ?? null;
                    @endphp
                    @if (($glassLook['starts'] ?? false) && ($glassLook['kind'] ?? 'start') !== 'start' && ! $loop->first)
                        <p data-glass-group>{{ $glassLook['name'] }}</p>
                    @endif
                    <a @if ($glassRow['url']) href="{{ $glassRow['url'] }}" @else aria-disabled="true" @endif
                       @if ($glassRow['active'] ?? false) aria-current="page" @endif>
                        <span data-glass-icon aria-hidden="true">
                            @if ($glassIcon)<x-ui.licon :name="$glassIcon" :size="16" />@endif
                        </span>
                        <span data-glass-label>{{ $glassRow['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </nav>
@endif

@if ($region === 'above-all')
    @php
        $glassWalls = \App\Core\Support\GlassWalls::all();
        $glassWall = \App\Core\Support\GlassWalls::chosen(auth()->user());
        $glassPrefs = \App\Core\Support\GlassPrefs::of(auth()->user());
    @endphp
    <div data-glass-wall aria-hidden="true" style="--glass-wall-url: url('{{ asset('looks/glass/'.$glassWall['file']) }}')"></div>
    <svg width="0" height="0" aria-hidden="true" style="position:absolute">
        <filter id="abos-lens" x="0" y="0" width="100%" height="100%" color-interpolation-filters="sRGB">
            <feTurbulence type="fractalNoise" baseFrequency="0.004 0.006" numOctaves="1" seed="3" result="n"/>
            <feGaussianBlur in="n" stdDeviation="6" result="nb"/>
            <feDisplacementMap id="abos-lens-map" in="SourceGraphic" in2="nb" scale="{{ $glassPrefs['lens'] }}" xChannelSelector="R" yChannelSelector="G"/>
        </filter>
    </svg>
@endif

