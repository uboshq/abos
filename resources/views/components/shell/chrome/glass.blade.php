@props(['menu' => [], 'region'])

{{-- ⭐ লিকুইড গ্লাস — পুরো পর্দার পিছনের ছবি আর কাচের বাঁকানো আলো (SVG লেন্স); মালিক, ২ ডিসেম্বর ২০২৬ ([[glass-look.css]]).
     ⓘ ছবি শুরুতে "বেগুনি (iPhone)"; হালকা ছবিতে (`light`) লেখা কালো হয় — iOS-এর মতো। --}}
{{-- ⭐ Apple-এর সাইডবার (মালিক "Ok", ৩ ডিসেম্বর ২০২৬; Apple HIG Sidebars): একটাই ভাসমান কাচের সাইডবার, প্রতিটা মডিউল এক
     ভাঁজ-করা ভাগ (disclosure) — নাম বাঁয়ে, তীর ডানে; ভিতরে তার পাতা, আইকনসহ। দুই ধাপের বেশি নয় (মডিউল → পাতা)।
     চলতি মডিউল খোলা থাকে, বাকিগুলো গুটানো। ⓘ অন্য রূপের মেনু ([[shell.sidebar]]) এই রূপে CSS-এ লুকায়, ছোঁয়া হয় না। --}}
@if ($region === 'rail-head')
    @php
        $glassRoute = (string) (request()->route()?->getName() ?? '');
        $glassModules = app(\App\Core\Services\MenuBuilder::class)->arranged($menu ?? [], auth()->user());
        // ⭐ Apple HIG Sidebars: সাইডবারের প্রতিটা সারিতে পরিচিত চিহ্ন (SF Symbols) — মডিউলের মাথাতেও (মালিক, ৩ ডিসেম্বর ২০২৬:
        //    "আইকন থাকার কথা ছিল?" — হ্যাঁ, Apple-এর নিয়মে থাকে)। Material-এর রেলের একই চিহ্ন ([[shell.chrome.material]])।
        $glassModuleIcon = [
            'master_data' => 'database', 'accounts' => 'calculator', 'finance' => 'landmark', 'fixed_assets' => 'building-2',
            'sales' => 'shopping-cart', 'customer' => 'users', 'credit_control' => 'scale', 'promotion' => 'gift',
            'purchase' => 'shopping-bag', 'supplier' => 'truck', 'inventory' => 'warehouse', 'approval' => 'badge-check',
            'assistant' => 'sparkles', 'copilot' => 'sparkles', 'messaging' => 'messages-square', 'mail' => 'messages-square',
            'notification' => 'bell', 'hr' => 'briefcase', 'documents' => 'file-text', 'executive' => 'chart-line',
            'governance' => 'shield-check', 'sales_intel' => 'trending-up', 'restaurant' => 'utensils', 'backup' => 'archive',
            'reports' => 'chart-bar', 'system' => 'settings', 'system_admin' => 'settings', 'admin' => 'settings',
        ];
    @endphp
    <nav data-glass-nav aria-label="{{ __('core.a11y.main_navigation') }}">
        @foreach ($glassModules as $glassModule)
            @php
                $glassRows = collect($glassModule['groups'] ?? [])->flatten(1)->values()->all();
                if ($glassRows === []) { continue; }
                $glassRows = \App\Core\Navigation\MenuLook::arrange((string) $glassModule['code'], $glassRows);
                $glassLooks = \App\Core\Navigation\MenuLook::forRows((string) $glassModule['code'], $glassRows);
                $glassHere = collect($glassRows)->contains(fn ($r) => (bool) ($r['active'] ?? false))
                    || str_starts_with($glassRoute, $glassModule['code'].'.');
            @endphp
            <details data-glass-module="{{ $glassModule['code'] }}" @if ($glassHere) open data-glass-here @endif>
                <summary>
                    <span data-glass-micon aria-hidden="true">@if (in_array($glassModule['code'], ['assistant', 'copilot'], true))<x-shell.copilot-mark size="bare" class="cq-rail" />@else<x-ui.licon :name="$glassModuleIcon[$glassModule['code']] ?? 'layout-dashboard'" :size="18" />@endif</span>
                    <span>{{ $glassModule['label'] }}</span>
                    <svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><path d="m9 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </summary>
                <div data-glass-items>
                    @foreach ($glassRows as $glassRow)
                        {{-- ⛔ এক-লাইনের @php(...) নয় — এই ফাইলে পরে @php…@endphp ব্লক আছে, Blade তখন এক-লাইনেরটাকে পরের @endphp পর্যন্ত গিলে
                             ফেলে (demo ৩ ডিসেম্বর: "unexpected token endif", Glass-এর সব পাতা 500)। --}}
                        @php
                            $glassIcon = $glassLooks[$loop->index]['icon'] ?? null;
                        @endphp
                        <a @if ($glassRow['url']) href="{{ $glassRow['url'] }}" @else aria-disabled="true" @endif
                           @if ($glassRow['active'] ?? false) aria-current="page" @endif>
                            <span data-glass-icon aria-hidden="true">
                                @if ($glassIcon)<x-ui.licon :name="$glassIcon" :size="16" />@endif
                            </span>
                            <span data-glass-label>{{ $glassRow['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </details>
        @endforeach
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

