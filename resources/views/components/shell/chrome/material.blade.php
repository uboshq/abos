@props(['menu' => [], 'region'])

{{-- ⭐ Material 3 Expressive — Google-এর নিয়মে (মালিক "Ok", ৩ ডিসেম্বর ২০২৬; নমুনা "google-material3.html"; Google m3.material.io
     "Navigation rail"): আলাদা পাশের মেনু (navigation drawer) নেই — Google ২০২৫ থেকে এটা আর রাখতে বলে না; একটাই navigation rail।
     · গুটানো (৯৬dp): মডিউলগুলো — আইকন গোল-চ্যাপ্টা ইঙ্গিতের (৫৬×৩২) ভিতরে, নিচে নাম; সাতটার বেশি নয়।
     · খোলা (২৮০dp): সব মডিউল ("আরও" মাথার নিচে বাকিগুলো), আর চলতি মডিউলের পাতাগুলো তার ঠিক নিচে।
     · ☰ আর ＋ তৈরি (FAB) রেলের মাথায় — উপরের বারের নিজের দুই বোতাম, CSS-এ রেলে বসে ([[material-look.css]]); markup একই।
     ⓘ গুটানো/খোলা = শেলের নিজের `$store.sidebar` ([[sidebar-state.js]]) — ☰ আগের মতোই তাকে বদলায়, মানুষের বাছাই মনে থাকে।
     ⛔ এক-লাইনের php-নির্দেশ নয় — এই ফাইলে php-ব্লক আছে ([[blade-inline-php-swallowed-3-dec]])। --}}
@if ($region === 'rail-head')
    @php
        $m3Route = (string) (request()->route()?->getName() ?? '');
        $m3Modules = app(\App\Core\Services\MenuBuilder::class)->arranged($menu ?? [], auth()->user());
        $m3Shown = 0;
        /*
         * ⓘ Google-এর রেলে এক রঙের রেখার চিহ্ন (Material Symbols, outlined) — ABOS-এর রঙিন মডিউল-ছবি (ইমোজি) নয়।
         *   মডিউলের চাবি → Lucide-এর একই ধাঁচের চিহ্ন ([[LucideIcons]]); অচেনা মডিউল → ড্যাশবোর্ডের চিহ্ন।
         */
        $m3Symbol = [
            'master_data' => 'database', 'accounts' => 'calculator', 'finance' => 'landmark', 'fixed_assets' => 'building-2',
            'sales' => 'shopping-cart', 'customer' => 'users', 'customers' => 'users', 'credit_control' => 'scale', 'promotion' => 'gift',
            'purchase' => 'shopping-bag', 'supplier' => 'truck', 'suppliers' => 'truck', 'inventory' => 'warehouse', 'stock' => 'warehouse',
            'approval' => 'badge-check', 'approvals' => 'badge-check', 'assistant' => 'sparkles', 'copilot' => 'sparkles',
            'messaging' => 'messages-square', 'mail' => 'messages-square', 'notification' => 'bell', 'notifications' => 'bell',
            'hr' => 'briefcase', 'documents' => 'file-text', 'executive' => 'chart-line', 'governance' => 'shield-check',
            'sales_intel' => 'trending-up', 'restaurant' => 'utensils', 'backup' => 'archive', 'reports' => 'chart-bar',
            'system' => 'settings', 'system_admin' => 'settings', 'admin' => 'settings',
        ];
    @endphp
    {{-- ⓘ Google: মাঝারি পর্দায় (১২৮০-এর নিচে) রেল গুটানো অবস্থায় খোলে, ☰ চাপলে পাতার উপরে ভাসে — তাই পাতা খোলার সময় এখানে
         গুটানো ধরা হয়; মানুষের বাছাই (localStorage) ছোঁয়া হয় না, কেবল এই পাতার অবস্থা ([[sidebar-state.js]] toggle() লেখে, এটা নয়)। --}}
    <nav data-m3-nav aria-label="{{ __('core.a11y.main_navigation') }}"
         x-data x-init="$store.sidebar.foldForMedium()" @click.outside="$store.sidebar.closeRailOutside($event)"
         :data-open="$store.sidebar.collapsed ? 'false' : 'true'">
        @foreach ($m3Modules as $m3Module)
            @php
                $m3Rows = collect($m3Module['groups'] ?? [])->flatten(1)->values()->all();
                if ($m3Rows === []) { continue; }
                $m3Rows = \App\Core\Navigation\MenuLook::arrange((string) $m3Module['code'], $m3Rows);
                $m3Looks = \App\Core\Navigation\MenuLook::forRows((string) $m3Module['code'], $m3Rows);
                $m3First = collect($m3Rows)->firstWhere('url', '!==', null);
                $m3Here = collect($m3Rows)->contains(fn ($r) => (bool) ($r['active'] ?? false))
                    || str_starts_with($m3Route, $m3Module['code'].'.');
                $m3Shown++;
            @endphp
            {{-- ⓘ Google: গুটানো রেলে ৩–৭টা গন্তব্য — বাকিগুলো খোলা রেলে "আরও"-র নিচে --}}
            @if ($m3Shown === 8)
                <p data-m3-more-head>{{ __('core.ui.material_more') }}</p>
            @endif
            <a data-m3-dest="{{ $m3Module['code'] }}" @if ($m3Shown > 7) data-m3-more @endif
               @if ($m3First) href="{{ $m3First['url'] }}" @else aria-disabled="true" @endif
               @if ($m3Here) aria-current="true" @endif
               title="{{ $m3Module['label'] }}">
                <span data-m3-ind aria-hidden="true">@if (in_array($m3Module['code'], ['assistant', 'copilot'], true))<x-shell.copilot-mark size="bare" class="cq-rail" />@else<span class="m3-sym">{{ \App\Core\Support\MaterialSymbols::for($m3Symbol[$m3Module['code']] ?? 'layout-dashboard') }}</span>@endif</span>
                <span data-m3-label>{{ $m3Module['label'] }}</span>
            </a>
            @if ($m3Here)
                <div data-m3-subs>
                    @foreach ($m3Rows as $m3Row)
                        @php
                            $m3Icon = $m3Looks[$loop->index]['icon'] ?? null;
                        @endphp
                        <a @if ($m3Row['url']) href="{{ $m3Row['url'] }}" @else aria-disabled="true" @endif
                           @if ($m3Row['active'] ?? false) aria-current="page" @endif>
                            <span data-m3-sub-icon aria-hidden="true">@if ($m3Icon)<span class="m3-sym m3-sym-sm">{{ \App\Core\Support\MaterialSymbols::for($m3Icon) }}</span>@endif</span>
                            <span>{{ $m3Row['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach
    </nav>
@endif
