{{--
    ⭐ নগদ, ব্যাংক ও MFS-এ আছে — হিসাব মডিউলের টাকার ঘরটাই (একই ঘর, একই চাবি, একই চিহ্ন)।
    ⓘ নিজের রূপে চার্টের ছকে ডোনাট — নমুনার "টাকা কোথায় আছে" (মালিক, ৭ ডিসেম্বর ২০২৬, dashboards-8-charts): মাঝে মোট, পাশে প্রতিটা ভাগ
      টাকায় আর ভাগে, নিচে আজ এসেছে/গেছে; চাপলে টাকার তালিকা। চার্ট লুকানো থাকলে (`chart` = false) আগের বাক্স হুবহু।
    ⓘ হলুদ পাড় আগের মতো (মালিক, ১৯ নভেম্বর ২০২৬) — পুরো পাড়, মাথার দাগ নয়।
--}}
@if ($chart)
    @php
        $moneyParts = [];
        foreach ($position->parts as $partLabel => $partValue) {
            $moneyParts[] = ['label' => (string) $partLabel, 'text' => (string) $partValue,
                'value' => max(0.0, \App\Core\Engines\Dashboard\Breakdown::number($partValue))];
        }
        $moneySum = array_sum(array_column($moneyParts, 'value'));
        $moneyColours = \App\Core\Dashboard\Viz\Svg::PALETTE;
        $ring = 2 * M_PI * 50;
        $drawn = 0.0;
    @endphp
    <section data-money-position data-board-chart="money" data-boxed class="hb-card hb-cash hb-chart hb-money">
        <p class="hb-h"><span><b>{{ $position->label }}</b></span><span>{{ __('home.money_as_booked') }}</span>
            <a href="{{ $position->href }}" data-money-door class="hb-more" @if ($position->definition) title="{{ $position->definition }}" @endif>{{ __('home.details') }} <span aria-hidden="true">→</span></a></p>
        <div class="hb-donut">
            <svg viewBox="0 0 140 140" role="img" aria-label="{{ $position->label }}: ৳{{ $position->value }}">
                <circle cx="70" cy="70" r="50" fill="none" stroke-width="18" class="hb-ring" />
                @foreach ($moneyParts as $i => $part)
                    @php $dash = $moneySum > 0 ? $part['value'] / $moneySum * $ring : 0.0; @endphp
                    @if ($dash > 0)
                        <circle cx="70" cy="70" r="50" fill="none" stroke="{{ $moneyColours[$i % count($moneyColours)] }}" stroke-width="18"
                                stroke-dasharray="{{ round($dash, 2) }} {{ round($ring - $dash, 2) }}" stroke-dashoffset="{{ round(-$drawn, 2) }}"
                                transform="rotate(-90 70 70)"><title>{{ $part['label'] }} · ৳{{ $part['text'] }}</title></circle>
                    @endif
                    @php $drawn += $dash; @endphp
                @endforeach
                <text x="70" y="74" text-anchor="middle" class="hb-centre" data-money-total>৳{{ $position->value }}</text>
            </svg>
            <div class="hb-legend" data-money-parts>
                @foreach ($moneyParts as $i => $part)
                    <div title="{{ $part['text'] }}" data-part="{{ $loop->iteration }}"><i style="background: {{ $moneyColours[$i % count($moneyColours)] }}"></i><span>{{ $part['label'] }}</span><b class="num">৳{{ $part['text'] }}</b><small class="num">{{ $moneySum > 0 ? round($part['value'] / $moneySum * 100) : 0 }}%</small></div>
                @endforeach
            </div>
        </div>
        @if ($position->tiles !== [])
            <div data-money-today class="hb-io">
                @foreach ($position->tiles as $heroTile)
                    <span data-money-tile="{{ $heroTile['tone'] }}">{{ $heroTile['label'] }}
                        <span data-money-tile-value @class(['hb-in' => $heroTile['tone'] === 'in', 'hb-out' => $heroTile['tone'] === 'out'])>{{ $heroTile['sign'] !== '' ? $heroTile['sign'].' ' : '' }}৳{{ $heroTile['value'] }}</span>
                        @if (filled($heroTile['hint'] ?? null))
                            <span data-money-tile-hint class="sr-only">{{ $heroTile['hint'] }}</span>
                        @endif
                    </span>
                @endforeach
            </div>
        @endif
    </section>
@else
    {{-- ⭐ নগদ, ব্যাংক ও MFS-এ আছে — আগের টাকার বাক্সই (একই ঘর, একই চাবি), নমুনার সাজে: বড় মোট, চার ভাগ, আজ এসেছে/গেছে --}}
    <section data-money-position data-boxed class="hb-card hb-cash">
        <a href="{{ $position->href }}" data-money-door class="absolute inset-0 rounded-(--radius-card)"
           aria-label="{{ $position->label }}" @if ($position->definition) title="{{ $position->definition }}" @endif></a>
        <p class="hb-h"><span><b>{{ $position->label }}</b></span><span>{{ __('home.money_as_booked') }}</span></p>
        <div class="hb-v num" data-money-total>৳{{ $position->value }}</div>
        <div data-money-parts class="hb-parts">
            @foreach ($position->parts as $partLabel => $partValue)
                <div title="{{ $partValue }}" data-part="{{ $loop->iteration }}">{{ $partLabel }}<b>৳{{ $partValue }}</b><i></i></div>
            @endforeach
        </div>
        @if ($position->tiles !== [])
            <div data-money-today class="hb-io">
                @foreach ($position->tiles as $heroTile)
                    <span data-money-tile="{{ $heroTile['tone'] }}">{{ $heroTile['label'] }}
                        <span data-money-tile-value @class(['hb-in' => $heroTile['tone'] === 'in', 'hb-out' => $heroTile['tone'] === 'out'])>{{ $heroTile['sign'] !== '' ? $heroTile['sign'].' ' : '' }}৳{{ $heroTile['value'] }}</span>
                        @if (filled($heroTile['hint'] ?? null))
                            <span data-money-tile-hint class="sr-only">{{ $heroTile['hint'] }}</span>
                        @endif
                    </span>
                @endforeach
            </div>
        @endif
    </section>
@endif
