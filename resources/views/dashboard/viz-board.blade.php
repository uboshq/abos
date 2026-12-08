{{--
    ⭐ গ্রাফের বোর্ড — মডিউলের ড্যাশবোর্ডের খোলার পর্দা (মালিক, ২০ নভেম্বর ২০২৬; নমুনা 5gynumii আর RoPEayT7 "ok")।
    এক মাপের কার্ড, সারিতে তিনটা (আটটা হলে চারটা); প্রতিটায় শিরোনাম, ডানে বড় অঙ্ক, নিচে এক লাইনের কথা, গ্রাফ, দরকার হলে রঙের নাম।
    ⓘ গ্রাফ সার্ভারেই SVG ([[App\Core\Dashboard\Viz\Svg]]); আঁকার কিছু না থাকলে "এই সময়ে কিছু নেই" — ফাঁকা অক্ষ নয়।
    ⓘ মাপ আর রং resources/css/viz-board.css-এ।

    ⭐ ABOS-এর নিজের পাঁচ রূপে (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে"): প্রথম বারোটা কার্ড চারটা করে তিন সারিতে,
      এক পর্দায় (খাড়া পর্দায় দুইটা করে ছয় সারি) — কার্ডের উচ্চতা পর্দা মেপে ([[viz-fit.js]]); বাকি কার্ড "আরও চার্ট"-এর নিচে।
      "এক নজরে" (`kpis`) কার্ডে চারটা সূচক, প্রতিটা নিজের উৎসে লিংক। ⛔ নকল রূপে আগের ছক হুবহু।
--}}
@php
    $vizCards = array_values($vizCards ?? []);
    $own = \App\Core\Support\Ui::viewerWearsOwnDashboard();
    // ⓘ প্রথম পর্দার সারি ভরা (মালিকের নিয়ম): বারোটা, বা ৮–১১টা হলে চারের গুণিতক পর্যন্ত — বাকিগুলো "আরও চার্ট"-এ, সেখানে যতটা ততটা ঘর (চার পর্যন্ত)
    $lead = count($vizCards) >= 12 ? 12 : (count($vizCards) >= 8 ? count($vizCards) - count($vizCards) % 4 : count($vizCards));
    $first = $own ? array_slice($vizCards, 0, $lead) : $vizCards;
    // ⭐ মালিক, ৮ ডিসেম্বর ২০২৬ (coordinator মারফত): প্রথম পর্দা চার্ট দিয়ে খোলে, লেখার ঘর চার্টের পরে — "এক নজরে"-র সূচকের ঘর
    //   (`kpis`) প্রথম পর্দার শেষে; একই কার্ড, একই পর্দা, কেবল ক্রম (একটাও হারায় না, কোনো অঙ্ক দুবার নয়)। ⛔ নকল রূপে আগের ক্রম।
    if ($own) {
        $first = [...array_filter($first, fn (array $c) => $c['kind'] !== 'kpis'), ...array_filter($first, fn (array $c) => $c['kind'] === 'kpis')];
    }
    $rest = $own ? array_slice($vizCards, $lead) : [];
    $cols = $own ? 4 : (count($vizCards) % 4 === 0 && count($vizCards) % 3 !== 0 ? 4 : 3);
    // ⓘ বিন্দুর রং থিমের টোকেনে (HTML-এর `background`) — ডার্কে নিজে বদলায়, পাতায় হাতে লেখা রং নয় ([[EveryScreenObeysTheThemeTest]])
    $dots = [\App\Core\Engines\Dashboard\Stat::GOOD => 'var(--color-status-ok)', \App\Core\Engines\Dashboard\Stat::WARN => 'var(--color-status-week)',
        \App\Core\Engines\Dashboard\Stat::BAD => 'var(--color-status-urgent)', \App\Core\Engines\Dashboard\Stat::NEUTRAL => 'var(--color-brand-600)'];
@endphp

@if ($vizCards !== [])
    @foreach (array_values(array_filter([$first, $rest])) as $part => $cards)
        @if ($part === 1)
            <h2 class="viz-more-title" data-viz-more-title>{{ __('core.viz.more_charts') }}</h2>
        @endif
        <div class="viz-board" data-viz-board{{ $own ? ($part === 0 ? ' data-viz-own data-viz-first' : ' data-viz-own data-viz-rest') : '' }} style="--viz-cols: {{ $own && $part === 1 ? min(4, count($cards)) : $cols }}">
            @foreach ($cards as $card)
                {{-- ⓘ এক লাইনের php(…) পরের php-ব্লক গিলে ফেলে (৩ ডিসেম্বরের শিক্ষা) — তাই খোলা-বন্ধ ব্লক। মন্তব্যে "at-php" শব্দ লিখো না: Blade মন্তব্য মোছার আগে php-ব্লক জমায় (৮ ডিসেম্বর demo-তে ১৬ বোর্ড 500) --}}
                @php $svg = $card['kind'] === 'kpis' ? null : \App\Core\Dashboard\Viz\Svg::render($card['kind'], $card['data'], $own ? 1.2 : 1.0); @endphp
                {{-- ⓘ data-chart — সব চার্টের সাধারণ চিহ্ন (হোম আর আগের প্যানেলের মতো), তাই চার্টের দাবিগুলো এখানেও চেনে --}}
                <section class="viz-card" data-viz-card="{{ $card['kind'] }}" data-chart="{{ $card['kind'] }}" style="--viz-edge: {{ $card['colour'] }}">
                    <header class="viz-head">
                        {{-- ⛔ `<h2 @if …>` নকল রূপে `<h2 >` লিখত — আগের ছক হুবহু থাকে না (Mac, ৭ ডিসেম্বর ২০২৬); নাম কেবল নিজের রূপে, ফাঁকা ছাড়া --}}
                        <h2{!! $own ? ' title="'.e($card['title']).'"' : '' !!}>{{ $card['title'] }}</h2>
                        @if ($card['value'] !== '')
                            <b class="num">{{ $card['value'] }}</b>
                        @endif
                    </header>
                    @if ($card['sub'] !== '')
                        <p class="viz-sub"{!! $own ? ' title="'.e($card['sub']).'"' : '' !!}>{{ $card['sub'] }}</p>
                    @endif

                    @if ($card['kind'] === 'kpis')
                        {{--
                            ⭐ এক নজরে — চার্টে (মালিক, ২০ নভেম্বর ২০২৬: সাধারণ তথ্যও চার্টে; coordinator ৮ ডিসেম্বর ২০২৬): শতাংশ গোল গেজে, টাকা আর
                              গোনা দাগে — দাগের দৈর্ঘ্য নিজের এককের সবচেয়ে বড়টার তুলনায় (টাকার সাথে গোনা মেশে না); সময়/মাপের মতো অঙ্ক লেখাই থাকে।
                              প্রতিটা ঘর আগের মতোই নিজের উৎসের লিংক; অঙ্ক, তুলনা আর ব্যাখ্যা একবারই — কিছু হারায় না।
                        --}}
                        @php
                            $kpiItems = $card['data']['items'] ?? [];
                            $kpiTop = [];
                            foreach ($kpiItems as $it) {
                                if (in_array($it['unit'] ?? 'text', ['money', 'count'], true)) {
                                    $kpiTop[$it['unit']] = max($kpiTop[$it['unit']] ?? 0.0, abs((float) $it['num']));
                                }
                            }
                        @endphp
                        <div class="viz-kpis viz-kpichart" data-viz-kpichart role="group" aria-label="{{ $card['title'] }}">
                            @foreach ($kpiItems as $item)
                                @php
                                    $unit = $item['unit'] ?? 'text';
                                    $tag = $item['href'] !== '' ? 'a' : 'div';
                                    $tint = $dots[$item['tone']] ?? $dots['neutral'];
                                @endphp
                                <{{ $tag }} @if ($item['href'] !== '') href="{{ $item['href'] }}" @endif class="viz-kpi viz-kpi-{{ $unit }}" data-viz-kpi data-stat title="{{ $item['hint'] }}">
                                    <span class="viz-kpi-label">{{ $item['label'] }}</span>
                                    @if ($unit === 'pct')
                                        <span class="viz-kpi-gauge" aria-hidden="true"><svg viewBox="0 0 44 44"><circle cx="22" cy="22" r="18" class="viz-kpi-track"></circle><circle cx="22" cy="22" r="18" class="viz-kpi-arc" style="stroke: {{ $tint }}; stroke-dasharray: {{ round(max(0, min(100, (float) $item['num'])) / 100 * 113.1, 1) }} 113.1"></circle></svg></span>
                                    @elseif ($unit === 'money' || $unit === 'count')
                                        @php $top = $kpiTop[$unit] ?? 0.0; @endphp
                                        <span class="viz-kpi-bar" aria-hidden="true"><i style="width: {{ $top > 0 && (float) $item['num'] != 0.0 ? max(3, round(abs((float) $item['num']) / $top * 100, 1)) : 0 }}%; background: {{ $tint }}"></i></span>
                                    @endif
                                    <span class="viz-kpi-value num">@if ($unit === 'text')<i aria-hidden="true" style="background: {{ $tint }}"></i>@endif{{ $item['value'] }}</span>
                                    <span @class(['viz-kpi-note', 'is-up' => $item['up'] === true, 'is-down' => $item['up'] === false])>{{ $item['note'] }}</span>
                                </{{ $tag }}>
                            @endforeach
                        </div>
                    @elseif ($svg === null)
                        <div class="viz-empty" data-viz-empty>{{ __('core.viz.empty') }}</div>
                    @else
                        {{-- ⓘ নাম ঘরটায় (চার্টের শিরোনাম), ভিতরের svg সাজ — axe svg-img-alt: নামহীন role="img" ছিল (১ ডিসেম্বর ২০২৬) --}}
                        <div class="viz-plot" role="img" aria-label="{{ $card['title'] }}{{ $own && $card['value'] !== '' ? ': '.$card['value'] : '' }}">{!! str_replace('role="img"', 'aria-hidden="true"', $svg) !!}</div>
                    @endif

                    @if (($card['legend'] !== [] && $svg !== null) || $card['href'] !== '')
                        <footer class="viz-foot">
                            @if ($card['legend'] !== [] && $svg !== null)
                                <span class="viz-legend">
                                    @foreach ($card['legend'] as [$name, $colour])
                                        <span><i style="background: {{ $colour }}"></i>{{ $name }}</span>
                                    @endforeach
                                </span>
                            @endif
                            @if ($card['href'] !== '')
                                <a href="{{ $card['href'] }}" class="viz-more">{{ __('core.viz.details') }} →</a>
                            @endif
                        </footer>
                    @elseif (! $own)
                        <footer class="viz-foot"></footer>
                    @endif
                </section>
            @endforeach
        </div>
    @endforeach
@endif
