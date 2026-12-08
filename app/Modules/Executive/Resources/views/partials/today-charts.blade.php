{{--
    ⭐ মালিকের কেন্দ্র — প্রথম পর্দায় বারোটা চার্ট (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে")।
    কেবল ABOS-এর নিজের রূপে ([[Ui::wearsOwnDashboard()]]); নকল রূপে পাতা আগের মতো।

    ১–২ এক নজরে — আটটা মূল সংখ্যা, চারটা করে (প্রতিটা ঘর ঐ কোম্পানির মডিউলের ড্যাশবোর্ডে যায়)
    ৩ গত ৩০ দিনের বিক্রি বনাম আদায় · ৪–৭ শাখা ধরে বিক্রি, আদায়, পাওনা, মজুদ · ৮ বাকি নিয়ন্ত্রণের চার সংখ্যা
    ৯ সতর্কতা · ১০ অনুমোদনের অপেক্ষায় · ১১–১২ এ মাসের সেরা ৫ ক্রেতা আর পণ্য (প্রতিটা নাম তার খাতায়/পণ্যে যায়)
    ⓘ প্রতিটা অঙ্ক [[Board]]/[[Alerts]]/[[Rankings]]/[[CreditHeadlines]]-এর — কোনো নতুন কোয়েরি নেই। ছক, সতর্কতা আর অপেক্ষার তালিকা নিচে
      থাকে (প্রতিটা কোম্পানির আলাদা লিংক সেখানে); শাখার চার্ট সেই ছকের সারাংশ, নমুনার মতো।
--}}
@php
    use App\Core\Dashboard\Viz\Card;
    use App\Core\Dashboard\Viz\Svg;
    use App\Core\Support\Money;
    use App\Modules\Executive\Services\Figures;

    // ⓘ রং: চার্টগুলো [[Svg]]-এর আঁকা SVG, রং তার `fill`/`stroke` গুণে — গুণ var(--…) পড়ে না, তাই সিরিজের রং চার্ট-যন্ত্রের নিজের
    //   ক্রমিক সারি ([[Svg::PALETTE]], আলো আর ডার্ক দুইয়েই পড়া যায় এমন বাছা; সব মডিউলের বোর্ড একই সারি নেয়)। লেখার রং ডার্কে বদলায়
    //   viz-board.css-এ। HTML অংশের রং (বিন্দু, সেরা পাঁচের দাগ) থিমের টোকেনে।
    // ⓘ অঙ্ক লেখা হয়েই (bcmath) — float নয় ([[MoneyIsNeverAFloatTest]]); আঁকার মাপ [[Svg]] নিজে নেয়
    $num = fn ($v): string => ($v === null || $v === Figures::HIDDEN || ! is_numeric($v)) ? '0' : bcadd((string) $v, '0', 4);
    $many = count($board['companies']) > 1;

    // ── এক নজরে — আটটা মূল সংখ্যা ──
    $figure = function (string $key) use ($board, $show, $single, $go): array {
        $hidden = $board['total'][$key] === Figures::HIDDEN;
        // ⭐ নিট বিক্রির ঘরে বিল আর ফেরত আলাদা (IFRS 15, ২০ অক্টোবর ২০২৬) — আগের আট ঘরের মতোই
        $hint = __('executive::figure.'.$key.'_hint');
        if ($key === Figures::SALES && ($board['sales_parts'] ?? null) !== null && ! $hidden) {
            $hint = __('executive::figure.sales_parts', [
                'billed' => $show($board['sales_parts']['billed'], $key),
                'returned' => $show($board['sales_parts']['returned'], $key),
            ]).' · '.$hint;
        }

        return [
            'key' => $key,
            'label' => __('executive::figure.'.$key),
            'value' => $show($board['total'][$key], $key),
            'note' => $board['partial'][$key] ? __('executive::today.partial') : __('executive::today.period_'.$board['period']),
            'hint' => $hint,
            'go' => $single !== null && ! $hidden ? $go($single['id'], $single['only'], 'module.dashboard', ['module' => Figures::dashboardOf($key)]) : null,
        ];
    };
    $glances = [
        ['title' => __('executive::today.glance'), 'items' => array_map($figure, array_slice(Figures::KEYS, 0, 4))],
        ['title' => __('executive::today.glance_more'), 'items' => array_map($figure, array_slice(Figures::KEYS, 4))],
    ];

    // ── শাখা ধরে — ছকের সারিগুলো থেকে (কোম্পানির মোট বা গোটা দলের মোট নয়) ──
    $branchRows = [];
    foreach ($board['companies'] as $company) {
        foreach ($company['rows'] as $row) {
            $branchRows[] = ['name' => $many ? $row['name'].' · '.$company['name'] : $row['name'], 'values' => $row['values']];
        }
    }
    $byBranch = function (string $key, string $colour) use ($branchRows, $num, $board): array {
        $rows = array_values(array_filter($branchRows, fn (array $r) => bccomp($num($r['values'][$key] ?? null), '0', 4) !== 0));
        usort($rows, fn (array $a, array $b) => bccomp($num($b['values'][$key]), $num($a['values'][$key]), 4));
        $rows = array_slice($rows, 0, 8);
        $total = array_reduce($branchRows, fn (string $c, array $r) => bcadd($c, $num($r['values'][$key] ?? null), 4), '0');

        return Card::make(__('executive::today.by_branch', ['figure' => __('executive::figure.'.$key)]), 'hbars', [
            'v' => array_map(fn (array $r) => $num($r['values'][$key]), $rows),
            'l' => array_map(fn (array $r) => $r['name'], $rows),
            'top' => array_map(fn (array $r) => Svg::short($num($r['values'][$key])), $rows),
            'color' => $colour,
        ], value: bccomp($total, '0', 4) !== 0 ? Svg::short($total) : '', sub: __('executive::today.period_'.$board['period']), href: '#executive-grid');
    };

    $cards = [];

    // ৩ · ধারা
    $trendRows = $board['trend'] ?? [];
    $step = max(1, (int) ceil(count($trendRows) / 7));
    $cards['trend'] = Card::make(__('executive::today.trend_title', ['days' => \App\Modules\Executive\Services\Board::TREND_DAYS]), 'line', [
        'v' => array_map(fn (array $p) => $num($p['sales']), $trendRows),
        'v2' => array_map(fn (array $p) => $num($p['collections']), $trendRows),
        'l' => array_map(fn (array $p, int $i) => $i % $step === 0 || $i === count($trendRows) - 1 ? $p['label'] : '', $trendRows, array_keys($trendRows)),
        'area' => false,
    ], legend: [[__('executive::figure.sales'), Svg::PALETTE[0]], [__('executive::figure.collections'), Svg::PALETTE[4]]]);

    // ৪–৭ · শাখা ধরে
    $cards['sales'] = $byBranch(Figures::SALES, Svg::PALETTE[0]);
    $cards['collections'] = $byBranch(Figures::COLLECTIONS, Svg::PALETTE[3]);
    $cards['receivable'] = $byBranch(Figures::RECEIVABLE, Svg::PALETTE[5]);
    $cards['stock'] = $byBranch(Figures::STOCK, Svg::PALETTE[1]);

    // ৯ · সতর্কতা — যেগুলো আছে
    $alertParts = array_values(array_filter($alerts, fn (array $a) => $a['total'] > 0));
    $alertTotal = array_sum(array_column($alertParts, 'total'));
    $cards['alerts'] = Card::make(__('executive::today.alerts_title'), 'donut', $alertParts === [] ? [] : [
        'c' => (string) $alertTotal, 'cs' => __('executive::today.alerts_title'),
        'p' => array_map(fn (array $a, int $i) => [__('executive::alert.'.$a['kind']), (int) $a['total'], Svg::PALETTE[$i % count(Svg::PALETTE)], (string) $a['total']],
            $alertParts, array_keys($alertParts)),
    ], value: (string) $alertTotal, href: '#executive-alerts');

    // ১০ · অনুমোদনের অপেক্ষায় — টাকা যার আছে
    $paid = array_slice(array_values(array_filter($waiting, fn (array $p) => $p['amount'] !== null)), 0, 8);
    $cards['waiting'] = Card::make(__('executive::today.waiting_title'), 'hbars', $paid === [] ? [] : [
        'v' => array_map(fn (array $p) => $num($p['amount']), $paid),
        'l' => array_map(fn (array $p) => $p['label'], $paid),
        'top' => array_map(fn (array $p) => Svg::short($num($p['amount'])), $paid),
        'color' => Svg::PALETTE[4],
    ], value: (string) count($waiting), href: '#executive-waiting');

    // ১১–১২ · সেরা পাঁচ — প্রতিটা নাম বোতাম (কোম্পানি বদলে খাতা বা পণ্য খোলে)
    $ranks = [];
    foreach ([['top_customers', $topCustomers, 'customer_name', 'net_sales'], ['top_products', $topProducts, 'product_name', 'revenue']] as [$title, $list, $labelKey, $measure]) {
        $peak = array_reduce($list['rows'], fn (string $m, array $r) => bccomp($num($r[$measure] ?? null), $m, 4) > 0 ? $num($r[$measure] ?? null) : $m, '0');
        $ranks[$title] = ['title' => __('executive::today.'.$title), 'refused' => $list['refused'], 'rows' => array_map(function (array $row) use ($title, $labelKey, $measure, $num, $peak, $go, $many) {
            [$route, $params] = $title === 'top_customers'
                ? ['accounts.report.show', ['slug' => 'customer-ledger', 'customer_id' => $row['customer_id'] ?? null]]
                : ['inventory.product.show', ['product' => $row['product_id'] ?? null]];

            return [
                'name' => ($row[$labelKey] ?? '—').($many ? ' · '.$row['company_name'] : ''),
                'value' => Money::format($row[$measure] ?? '0', 0),
                'width' => bccomp($peak, '0', 4) > 0 ? bcdiv(bcmul($num($row[$measure] ?? null), '100', 4), $peak, 1) : '0',
                'go' => $go($row['company_id'], $row['company_only'] ?? null, $route, $params),
            ];
        }, $list['rows'])];
    }

    $creditLabel = fn (string $key) => __('executive::today.credit_'.$key);
@endphp

<div class="viz-board" data-viz-board data-viz-own data-viz-first data-executive-charts style="--viz-cols: 4">
    {{-- ১–২ · এক নজরে --}}
    @foreach ($glances as $glance)
        <section class="viz-card" data-viz-card="kpis" data-executive-glance>
            <header class="viz-head"><h2 title="{{ $glance['title'] }}">{{ $glance['title'] }}</h2></header>
            <div class="viz-kpis" role="group" aria-label="{{ $glance['title'] }}" data-headline>
                @foreach ($glance['items'] as $item)
                    @if ($item['go'] !== null)
                        <button type="submit" form="executive-open" name="go" value="{{ $item['go'] }}" class="viz-kpi" data-figure="{{ $item['key'] }}" title="{{ $item['hint'] }}">
                    @else
                        <a href="#executive-grid" class="viz-kpi" data-figure="{{ $item['key'] }}" title="{{ $item['hint'] }}">
                    @endif
                            <span class="viz-kpi-label">{{ $item['label'] }}</span>
                            <span class="viz-kpi-value num">{{ $item['value'] }}</span>
                            <span class="viz-kpi-note">{{ $item['note'] }}</span>
                    @if ($item['go'] !== null)
                        </button>
                    @else
                        </a>
                    @endif
                @endforeach
            </div>
        </section>
    @endforeach

    @foreach (['trend', 'sales', 'collections'] as $key)
        @include('executive::partials.today-chart', ['card' => $cards[$key]])
    @endforeach

    {{-- ৮ · বাকি নিয়ন্ত্রণ — চাপলে ঐ কোম্পানির বাকির ড্যাশবোর্ড --}}
    @if ($credit !== null)
        <section class="viz-card" data-viz-card="kpis" data-credit>
            <header class="viz-head"><h2>{{ __('executive::today.credit_title') }}@if ($credit['partial'])<span title="{{ __('executive::today.partial') }}">*</span>@endif</h2></header>
            <div class="viz-kpis" role="group" aria-label="{{ __('executive::today.credit_title') }}">
                @foreach (\App\Modules\Executive\Services\CreditHeadlines::KEYS as $key)
                    <div class="viz-kpi" data-credit-figure="{{ $key }}">
                        <span class="viz-kpi-label">{{ $creditLabel($key) }}</span>
                        <span class="viz-kpi-value num">{{ in_array($key, ['exposure', 'overdue'], true) ? Money::format($credit['totals'][$key], 0) : (int) $credit['totals'][$key] }}</span>
                    </div>
                @endforeach
            </div>
            <footer class="viz-foot">
                <span class="viz-legend">
                    @foreach ($credit['companies'] as $part)
                        <button type="submit" form="executive-open" name="go" data-credit-company="{{ $part['id'] }}"
                                value="{{ $go($part['id'], $part['only'], 'module.dashboard', ['module' => 'credit_control']) }}"
                                class="viz-more">{{ $part['name'] }}: {{ Money::format($part['values']['exposure'], 0) }} →</button>
                    @endforeach
                </span>
            </footer>
        </section>
    @endif

    @foreach (['receivable', 'stock', 'alerts', 'waiting'] as $key)
        @include('executive::partials.today-chart', ['card' => $cards[$key]])
    @endforeach

    {{-- ১১–১২ · সেরা পাঁচ --}}
    @foreach ($ranks as $title => $rank)
        <section class="viz-card" data-viz-card="rank" data-top="{{ $title }}">
            <header class="viz-head"><h2>{{ $rank['title'] }}</h2></header>
            @if ($rank['rows'] === [])
                <div class="viz-empty" data-viz-empty>{{ __('executive::today.nobody_yet') }}</div>
            @else
                <ol class="viz-rank">
                    @foreach ($rank['rows'] as $row)
                        <li>
                            <button type="submit" form="executive-open" name="go" value="{{ $row['go'] }}" class="viz-rank-name" title="{{ $row['name'] }}">{{ $row['name'] }}</button>
                            <span class="viz-rank-bar" aria-hidden="true"><i style="width: {{ $row['width'] }}%"></i></span>
                            <b class="num">{{ $row['value'] }}</b>
                        </li>
                    @endforeach
                </ol>
            @endif
            @if ($rank['refused'] !== [])
                <footer class="viz-foot"><span class="viz-legend">{{ __('executive::today.refused', ['companies' => implode(', ', $rank['refused'])]) }}</span></footer>
            @endif
        </section>
    @endforeach
</div>
