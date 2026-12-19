{{--
    ⭐ হোমের বোর্ডের একটা ঘর — বোর্ডের নিজের (বিক্রি, আদায় …) বা মডিউলের নিজের ঘর (বকেয়া, মজুদ, নিট বিক্রি) তার জায়গায় (`widget`)।
    ⓘ দুই জায়গায় আঁকা হয়: নিজের রূপে চার্টের ছকের "এক নজরে" কার্ডে (মালিক, ৭ ডিসেম্বর ২০২৬, নমুনা dashboards-8-charts), আর চার্ট লুকানো
      থাকলে আগের ঘরের সারিতে — একই ঘর, একই চিহ্ন ([[workspace.home-abos]])।
--}}
@php
    $spark = array_map('floatval', $tile['spark'] ?? []);
    $peak = $spark === [] ? 0.0 : max($spark);
    $floor = $spark === [] ? 0.0 : min($spark);
    $widget = $tile['widget'] ?? null;
    // ⭐ ঘরের চিহ্ন — নিজের রঙের টাইলে সাদা (মালিক, ১৬ ডিসেম্বর ২০২৬; Fiori/Salesforce-এর KPI কার্ডের মতো)
    $tileIcon = ['sales' => 'trending-up', 'collection' => 'hand-coins', 'dues' => 'wallet', 'profit' => 'chart-line',
        'stock' => 'package', 'active_shops' => 'store', 'bills' => 'receipt-text'][$tile['key']] ?? 'activity';
@endphp
@if ($widget)
    {{-- ⓘ মডিউলের নিজের ঘর (বকেয়া · মজুদ) — নাম, অঙ্ক, ব্যাখ্যা হুবহু; বোর্ডের ছোট লেখা নিচে --}}
    <a href="{{ $widget->href }}" data-kpi data-boxed
       @if ($tile['key'] === 'dues') data-home-owed @elseif ($tile['key'] === 'sales') data-home-sales @else data-home-stock @endif
       class="hb-card hb-tile" style="--hb-tone: {{ $tile['tone'] }}"
       @if ($widget->definition) title="{{ $widget->definition }}" @endif>
        <span class="hb-ico" aria-hidden="true"><x-ui.licon :name="$tileIcon" :size="20" /></span>
        <span class="hb-lb" data-kpi-label>{{ $widget->label }}</span>
        <span class="hb-v">৳<span class="num" data-kpi-value>{{ $widget->value }}</span></span>
        @if ($widget->hint)
            <span class="hb-s"><span data-kpi-hint>{{ $widget->hint }}</span></span>
        @endif
        {{-- ⓘ বোর্ডের তুলনা (▲/▼ শতাংশ) আর তার লেখা একসাথে — লেখাটা ("গত মাসের একই দিন পর্যন্ত") শতাংশ ছাড়া একা বসলে কিছু বলে না --}}
        @if (filled($tile['sub'] ?? null) || ($tile['delta'] ?? null))
            <span class="hb-s" data-board-tile-sub>
                @if ($tile['delta'] ?? null)
                    <span class="{{ $tile['delta']['up'] ? 'hb-up' : 'hb-down' }}" data-board-delta>{{ $tile['delta']['up'] ? '▲' : '▼' }} {{ $tile['delta']['text'] }}</span>
                @endif
                {{ $tile['sub'] ?? '' }}
            </span>
        @endif
        {{-- ⓘ বোর্ডের ছোট রেখা থাকলে সেটাও (বিক্রির ঘরে) — কিছু হারায় না --}}
        @if (count($spark) > 1 && $peak > $floor)
            @php
                $step = 74 / (count($spark) - 1);
                $points = [];
                foreach ($spark as $i => $value) {
                    $points[] = round(2 + $i * $step, 1).','.round(27 - (($value - $floor) / ($peak - $floor)) * 22, 1);
                }
            @endphp
            <svg viewBox="0 0 78 30" aria-hidden="true"><polyline points="{{ implode(' ', $points) }}" fill="none" stroke="{{ $tile['tone'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" /></svg>
        @endif
    </a>
@else
    <a @if (\App\Core\Support\OpenLink::of($tile['href']) !== '') href="{{ $tile['href'] }}" @endif data-board-tile="{{ $tile['key'] }}" data-boxed
       class="hb-card hb-tile" style="--hb-tone: {{ $tile['tone'] }}">
        <span class="hb-ico" aria-hidden="true"><x-ui.licon :name="$tileIcon" :size="20" /></span>
        <span class="hb-lb" data-board-tile-label>{{ $tile['label'] }}</span>
        <span class="hb-v num" data-board-tile-value>{{ $tile['value'] }}</span>
        <span class="hb-s" data-board-tile-sub>
            @if ($tile['delta'])
                <span class="{{ $tile['delta']['up'] ? 'hb-up' : 'hb-down' }}" data-board-delta>{{ $tile['delta']['up'] ? '▲' : '▼' }} {{ $tile['delta']['text'] }}</span>
            @endif
            {{ $tile['sub'] }}
        </span>
        @if (filled($tile['note'] ?? null))
            <span class="hb-s" data-board-note>{{ $tile['note'] }}</span>
        @endif
        @if (count($spark) > 1 && $peak > $floor)
            @php
                $step = 74 / (count($spark) - 1);
                $points = [];
                foreach ($spark as $i => $value) {
                    $points[] = round(2 + $i * $step, 1).','.round(27 - (($value - $floor) / ($peak - $floor)) * 22, 1);
                }
            @endphp
            <svg viewBox="0 0 78 30" aria-hidden="true"><polyline points="{{ implode(' ', $points) }}" fill="none" stroke="{{ $tile['tone'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" /></svg>
        @endif
    </a>
@endif
