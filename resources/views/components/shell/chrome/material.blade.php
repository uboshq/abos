@props(['menu' => [], 'region'])

{{-- ⭐ Material 3 — বাঁয়ের মেনু ABOS Smart-এর ধারায় (মালিক, ৫ ডিসেম্বর ২০২৬: নমুনা "ম্যাটেরিয়াল-সাইডবার-নমুনা (৫ ডিসেম্বর ২০২৬).html";
     "এটাই লাইভে দাও" + "উপরে যেখানে বসছে এখান থেকে সিলেক্ট করে নিলাম, নিচে আর করার দরকার নাই"):
     · মাথায় চলতি মডিউল — তীর (expand_more) সহ বোতাম; চাপলে সব মডিউলের তালিকা ঠিক নিচে খোলে (M3 menu), বাছলে সেই মডিউলে যায়।
     · তার নিচে কেবল চলতি মডিউলের পাতাগুলো, দলের নামসহ। নিচে আর কোনো মডিউল-বাছাই নেই।
     · গুটানো (৯৬dp): মাথায় মডিউলের চিহ্ন (চাপলে একই তালিকা), নিচে পাতার চিহ্ন আর ছোট নাম। স্ক্রলবার দেখা যায় না, চাকায় স্ক্রল হয়।
     · তালিকার খোলা/বন্ধ = ABOS Smart-এর একই `modulePicker` ([[module-picker.js]]) — খোঁজা/সাজানো এখানে নেই, তাই সেগুলোর markup নেই।
     ⓘ গুটানো/খোলা = শেলের নিজের `$store.sidebar` ([[sidebar-state.js]]) — ☰ আগের মতোই তাকে বদলায়।
     ⛔ এক-লাইনের php-নির্দেশ নয় — এই ফাইলে php-ব্লক আছে ([[blade-inline-php-swallowed-3-dec]])। --}}
@if ($region === 'rail-head')
    @php
        $m3Route = (string) (request()->route()?->getName() ?? '');
        $m3Symbol = [
            'master_data' => 'database', 'accounts' => 'calculator', 'finance' => 'landmark', 'fixed_assets' => 'building-2',
            'sales' => 'shopping-cart', 'customer' => 'users', 'customers' => 'users', 'credit_control' => 'scale', 'promotion' => 'gift',
            'purchase' => 'shopping-bag', 'supplier' => 'truck', 'suppliers' => 'truck', 'inventory' => 'warehouse', 'stock' => 'warehouse',
            'approval' => 'badge-check', 'approvals' => 'badge-check', 'assistant' => 'sparkles', 'copilot' => 'sparkles',
            'messaging' => 'messages-square', 'mail' => 'messages-square', 'notification' => 'bell', 'notifications' => 'bell',
            'hr' => 'briefcase', 'documents' => 'file-text', 'executive' => 'chart-line', 'governance' => 'shield-check',
            'sales_intel' => 'trending-up', 'restaurant' => 'utensils', 'backup' => 'archive', 'platform' => 'globe', 'reports' => 'chart-bar',
            'system' => 'settings', 'system_admin' => 'settings', 'admin' => 'settings',
        ];

        // ⓘ প্রতিটা মডিউল: প্রথম খোলা পাতা, সাজানো সারি, আর "এখানে কি না" — একটাও খোলা পাতা নেই এমন মডিউল তালিকায় নেই
        $m3All = [];
        foreach (app(\App\Core\Services\MenuBuilder::class)->arranged($menu ?? [], auth()->user()) as $m3Module) {
            $m3Rows = collect($m3Module['groups'] ?? [])->flatten(1)->values()->all();
            $m3First = collect($m3Rows)->firstWhere('url', '!==', null);
            if ($m3First === null) {
                continue;
            }
            $m3Rows = \App\Core\Navigation\MenuLook::arrange((string) $m3Module['code'], $m3Rows);
            $m3All[] = [
                'code' => (string) $m3Module['code'],
                'label' => (string) $m3Module['label'],
                'section' => $m3Module['section'] ?? null,
                'url' => $m3First['url'],
                'rows' => $m3Rows,
                'sym' => \App\Core\Support\MaterialSymbols::for($m3Symbol[$m3Module['code']] ?? 'layout-dashboard'),
                'here' => collect($m3Rows)->contains(fn ($r) => (bool) ($r['active'] ?? false))
                    || str_starts_with($m3Route, $m3Module['code'].'.'),
            ];
        }

        // ⓘ চলতি মডিউল — চালু পাতার মডিউল; ড্যাশবোর্ডে (কোনোটা "এখানে" নয়) প্রথম কাজের মডিউল, ABOS Smart-এর একই নিয়ম ([[chrome/rose.blade.php]])
        $m3Cur = collect($m3All)->firstWhere('here', true)
            ?? collect($m3All)->first(fn ($m) => ! in_array($m['section'], ['top', 'system'], true))
            ?? ($m3All[0] ?? null);
        $m3Looks = $m3Cur ? \App\Core\Navigation\MenuLook::forRows($m3Cur['code'], $m3Cur['rows']) : [];
    @endphp
    <nav data-m3-nav aria-label="{{ __('core.a11y.main_navigation') }}"
         x-data x-init="$store.sidebar.foldForMedium()" @click.outside="$store.sidebar.closeRailOutside($event)"
         :data-open="$store.sidebar.collapsed ? 'false' : 'true'">
        @if ($m3Cur)
            <div x-data="modulePicker" data-m3-switch data-save="{{ route('rail.layout') }}"
                 @keydown.escape.window="close()" @click.outside="away()">
                <button type="button" data-m3-now @click="toggle()" :aria-expanded="openFlag" aria-controls="m3-modmenu"
                        aria-label="{{ $m3Cur['label'] }} — {{ __('core.ui.material_pick') }}" title="{{ __('core.ui.material_pick') }}">
                    <span data-m3-badge aria-hidden="true">@if (in_array($m3Cur['code'], ['assistant', 'copilot'], true))<x-ui.ai-mark :size="22" class="cq-rail" />@else<span class="m3-sym">{{ $m3Cur['sym'] }}</span>@endif</span>
                    <span data-m3-now-text>
                        <span data-m3-now-cap>{{ __('core.ui.material_current') }}</span>
                        <span data-m3-now-name>{{ $m3Cur['label'] }}</span>
                    </span>
                    <span class="m3-sym" data-m3-arrow aria-hidden="true">expand_more</span>
                </button>

                <div id="m3-modmenu" data-m3-modmenu x-show="open" x-cloak>
                    <p data-m3-modmenu-head>{{ __('core.ui.material_pick') }}</p>
                    <ol data-picker-rows>
                        @foreach ($m3All as $m3Item)
                            <li data-picker-row="{{ $m3Item['code'] }}" data-pinned="0">
                                <a href="{{ $m3Item['url'] }}" data-picker-link @click="follow($event)"
                                   @if ($m3Item['code'] === $m3Cur['code']) aria-current="true" @endif>
                                    <span class="m3-sym" aria-hidden="true">{{ $m3Item['sym'] }}</span>
                                    <span data-m3-modmenu-name>{{ $m3Item['label'] }}</span>
                                    @if ($m3Item['code'] === $m3Cur['code'])
                                        <span class="m3-sym m3-sym-sm" data-m3-check aria-hidden="true">check</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>

            {{-- ⓘ চলতি মডিউলের পাতা — দলের নাম (মেনুর ধরন, [[MenuLook::forRows()]]) নতুন দল শুরুর আগে; গুটানো রেলে কেবল চিহ্ন + ছোট নাম --}}
            <div data-m3-subs>
                @foreach ($m3Cur['rows'] as $m3Row)
                    @php
                        $m3Look = $m3Looks[$loop->index] ?? [];
                        $m3Icon = $m3Look['icon'] ?? null;
                    @endphp
                    @if (($m3Look['starts'] ?? false) && ($m3Look['kind'] ?? 'start') !== 'start' && ! $loop->first)
                        <p data-m3-group>{{ $m3Look['name'] }}</p>
                    @endif
                    <a @if ($m3Row['url']) href="{{ $m3Row['url'] }}" @else aria-disabled="true" @endif
                       @if ($m3Row['active'] ?? false) aria-current="page" @endif
                       title="{{ $m3Row['label'] }}">
                        <span data-m3-sub-icon aria-hidden="true">@if (in_array($m3Icon, ['brain', 'assistant'], true))<x-ui.ai-mark :size="20" />@else<span class="m3-sym m3-sym-sm">{{ \App\Core\Support\MaterialSymbols::for($m3Icon ?? 'circle') }}</span>@endif</span>
                        <span data-m3-sub-label>{{ $m3Row['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </nav>
@endif
