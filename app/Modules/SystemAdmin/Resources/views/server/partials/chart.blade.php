{{--
    ⭐ সার্ভারের একটা সময়ের চার্ট — সার্ভারেই আঁকা, জাভাস্ক্রিপ্ট নেই (নমুনার CPU/RAM/তাপ/নেটওয়ার্ক চার্ট)।
    ⓘ রেখা SVG-তে; অক্ষের লেখা HTML-এ, ১২px — SVG ছোট হলেও লেখা ছোট হয় না ([[Series::TEXT_PX]]-এর একই নিয়ম)।
    ⓘ `series` = [['points' => [['at','value']…], 'name' => …, 'tone' => 1..4]]; `max` স্থির ছাদ (% হলে ১০০), না দিলে সবচেয়ে বড় মান;
      `line` = সতর্কসীমার দাগ (RAM ৯০%); `bands` = তাপের চার ভাগ, পেছনে হালকা রঙে।
    ⛔ মাপ না থাকলে ফাঁকা চার্ট নয় — "এখনো মাপ নেই" লেখা।
--}}
@php
    $max ??= null;
    $line ??= null;
    $bands ??= null;
    $unit ??= '';
    $tall ??= false;
    $all = collect($series)->flatMap(fn ($s) => collect($s['points'])->pluck('value'))->filter(fn ($v) => is_numeric($v));
    $top = $max !== null ? \App\Modules\SystemAdmin\ServerWatch\Measure::of($max) : max(1.0, \App\Modules\SystemAdmin\ServerWatch\Measure::of(($all->max() ?? 0)) * 1.15);
    $points = collect($series)->first()['points'] ?? [];
    $colours = [1 => 'var(--color-chart-1)', 2 => 'var(--color-chart-2)', 3 => 'var(--color-chart-3)', 4 => 'var(--color-chart-4)'];
    $y = fn (float $v) => round(100 - min(100, max(0, 100 * $v / $top)), 2);
    $path = function (array $pts) use ($y) {
        $n = count($pts);
        return collect($pts)->values()->map(fn ($p, $i) => round($n > 1 ? 300 * $i / ($n - 1) : 150, 2).','.$y(\App\Modules\SystemAdmin\ServerWatch\Measure::of($p['value'])))->implode(' ');
    };
    $tick = fn (float $v) => $v >= 100 ? number_format($v) : rtrim(rtrim(number_format($v, 1), '0'), '.');
    $time = fn (?string $at) => $at ? \Illuminate\Support\Carbon::parse($at)->setTimezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat(count($points) && \Illuminate\Support\Carbon::parse($points[0]['at'])->diffInHours(\Illuminate\Support\Carbon::parse(end($points)['at'])) > 30 ? 'j M' : 'H:i') : '';
@endphp

@if ($all->isEmpty())
    <p class="sv-none">{{ __('system_admin::server.no_points') }}</p>
@else
    <div class="sv-chart" @if ($tall) data-tall @endif role="img" aria-label="{{ $label }}">
        <div class="sv-y" aria-hidden="true"><span>{{ $tick($top) }}{{ $unit }}</span><span>{{ $tick($top / 2) }}</span><span>0</span></div>
        <svg viewBox="0 0 300 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">
            @foreach ((array) $bands as $band)
                <rect x="0" width="300" y="{{ $y(\App\Modules\SystemAdmin\ServerWatch\Measure::of($band['to'])) }}" height="{{ max(0, $y(\App\Modules\SystemAdmin\ServerWatch\Measure::of($band['from'])) - $y(\App\Modules\SystemAdmin\ServerWatch\Measure::of($band['to']))) }}"
                      fill="{{ $band['colour'] }}" fill-opacity="0.1" />
            @endforeach
            @foreach ([0.25, 0.5, 0.75] as $g)
                <line x1="0" x2="300" y1="{{ 100 * $g }}" y2="{{ 100 * $g }}" stroke="var(--color-border)" stroke-width="1" vector-effect="non-scaling-stroke" />
            @endforeach
            @if ($line !== null)
                <line x1="0" x2="300" y1="{{ $y(\App\Modules\SystemAdmin\ServerWatch\Measure::of($line)) }}" y2="{{ $y(\App\Modules\SystemAdmin\ServerWatch\Measure::of($line)) }}" stroke="var(--color-danger)" stroke-width="1.5"
                      stroke-dasharray="5 4" vector-effect="non-scaling-stroke" />
            @endif
            @foreach ($series as $s)
                @php($d = $path($s['points']))
                @if (count($s['points']) > 0)
                    <polygon points="0,100 {{ $d }} 300,100" fill="{{ $colours[$s['tone'] ?? 1] }}" fill-opacity="0.12" />
                    <polyline points="{{ $d }}" fill="none" stroke="{{ $colours[$s['tone'] ?? 1] }}" stroke-width="2"
                              stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                @endif
            @endforeach
        </svg>
        <div class="sv-x" aria-hidden="true">
            <span>{{ $time($points[0]['at'] ?? null) }}</span>
            <span>{{ $time($points[intdiv(count($points), 2)]['at'] ?? null) }}</span>
            <span>{{ $time(end($points)['at'] ?? null) }}</span>
        </div>
    </div>
    @if (count($series) > 1)
        <div class="sv-legend">
            @foreach ($series as $s)
                <span><i style="--sv-c: {{ $colours[$s['tone'] ?? 1] }}"></i>{{ $s['name'] }}</span>
            @endforeach
        </div>
    @endif
    {{-- ⓘ পর্দা-পাঠকের জন্য: সর্বশেষ আর সর্বোচ্চ মান --}}
    <p class="sr-only">
        @foreach ($series as $s)
            {{ $s['name'] ?? $label }}: {{ __('system_admin::server.chart_now_peak', ['now' => $tick(\App\Modules\SystemAdmin\ServerWatch\Measure::of((end($s['points'])['value'] ?? 0))), 'peak' => $tick(\App\Modules\SystemAdmin\ServerWatch\Measure::of(collect($s['points'])->max('value'))), 'unit' => $unit]) }}
        @endforeach
    </p>
@endif
