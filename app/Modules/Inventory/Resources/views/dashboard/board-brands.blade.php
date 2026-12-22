{{--
    Stock by brand, the whole book — the inventory dashboard's last section, full width (owner, 20 Dec 2026: 100–500 brands).
    Treemap: the top 10 / 20 / 50 brands by cost value and one "Others" box (squarified, [[BrandBook::treemap()]]); a brand's box
    opens its stock. List: every brand, searchable and sortable, its colour chip the same as its box (grey when it sits in "Others").
    The behaviour is resources/js/brand-book.js (Alpine CSP component); without script the list and the Top 20 treemap still show.
    ⚠ No <a> inside the SVG: an SVG link's href is an object, not a string, and Cloudflare's email-decode script (on every demo
    and live page) throws on it. A box carries data-href and opens through openBox(); the list's own links serve the keyboard.
--}}
@php
    $rows = $book['rows'];
    $total = $book['total'];
    $short = fn (string $v) => \App\Modules\Inventory\Dashboard\InventoryBoard::short($v);
    $paint = \App\Modules\Inventory\Dashboard\BrandBook::PAINT;
    $others = \App\Modules\Inventory\Dashboard\BrandBook::OTHERS_PAINT;
    $tops = \App\Modules\Inventory\Dashboard\BrandBook::TOPS;
    $start = 20;
    $hrefs = [];
    foreach ($rows as $r) {
        $hrefs[$r['id']] = \App\Modules\Inventory\Dashboard\BrandBook::href((int) $r['id']);
    }
    $fill = fn (?int $paintAt) => $paintAt === null ? "var(--color-dash-{$others[1]})" : "var(--color-dash-{$paint[$paintAt % count($paint)][1]})";
@endphp

<section class="ib-card ib-book" data-inv-brand-book x-data="brandBook">
    <header class="ib-book-head">
        <div class="ib-book-name">
            <h2>{{ __('inventory::board.bb.title') }}</h2>
            <p>{{ __('inventory::board.bb.sub', ['n' => count($rows), 'value' => $short($total)]) }}</p>
        </div>
        @if ($rows !== [])
            <div class="ib-tools">
                <div class="ib-tops" role="group" aria-label="{{ __('inventory::board.bb.top') }}">
                    <span aria-hidden="true">{{ __('inventory::board.bb.top') }}</span>
                    @foreach ($tops as $n)
                        <button type="button" data-top="{{ $n }}" aria-pressed="{{ $n === $start ? 'true' : 'false' }}" @click="pickTop">{{ __('inventory::board.bb.top_n', ['n' => $n]) }}</button>
                    @endforeach
                </div>
                <label class="ib-search">
                    <span class="sr-only">{{ __('inventory::board.bb.search') }}</span>
                    <x-ui.icon name="search" :size="16" />
                    <input type="search" placeholder="{{ __('inventory::board.bb.search') }}" autocomplete="off" @input="search">
                </label>
            </div>
        @endif
    </header>

    @if ($rows === [])
        <p class="ib-empty">{{ __('inventory::board.b.none') }}</p>
    @else
        <div class="ib-book-body">
            <div data-ib-tree>
                @foreach ($trees as $n => $boxes)
                    <div data-tree-top="{{ $n }}" @if ($n !== $start) hidden @endif>
                        <svg role="group" aria-label="{{ __('inventory::board.bb.tree') }}" viewBox="0 0 {{ \App\Modules\Inventory\Dashboard\BrandBook::W }} {{ \App\Modules\Inventory\Dashboard\BrandBook::H }}" class="ib-tree-svg">
                            <defs>
                                @foreach ([...$paint, $others] as $k => [$light, $dark])
                                    <linearGradient id="ib{{ $n }}g{{ $k }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--color-dash-{{ $light }})"></stop><stop offset="1" stop-color="var(--color-dash-{{ $dark }})"></stop></linearGradient>
                                @endforeach
                            </defs>
                            @foreach ($boxes as $b)
                                @php
                                    $clip = 'ib'.$n.'c'.$loop->index;
                                    $g = $b['paint'] === null ? count($paint) : $b['paint'] % count($paint);
                                    $href = $b['id'] === null ? '' : ($hrefs[$b['id']] ?? '');
                                    $name = $b['id'] === null ? __('inventory::board.bb.others', ['n' => $b['count']]) : $b['name'];
                                    $tip = $name.' · '.$short($b['value']).' · '.$b['share'].'%';
                                    $tip .= $href !== '' ? ' — '.__('inventory::board.bb.open', ['name' => $b['name']]) : '';
                                    $fits = $b['w'] >= 56 && $b['h'] >= 28;
                                    $chars = max(3, (int) floor(($b['w'] - 16) / 7.6));
                                    $big = $b['w'] >= 150 && $b['h'] >= 80;
                                @endphp
                                <g @class(['ib-box', 'is-link' => $href !== '']) @if ($href !== '') data-href="{{ $href }}" @click="openBox" @endif>
                                    <clipPath id="{{ $clip }}"><rect x="{{ round($b['x'], 2) }}" y="{{ round($b['y'], 2) }}" width="{{ round(max($b['w'] - 8, 0), 2) }}" height="{{ round(max($b['h'], 0), 2) }}"></rect></clipPath>
                                    <rect x="{{ round($b['x'], 2) }}" y="{{ round($b['y'], 2) }}" width="{{ round(max($b['w'], 0), 2) }}" height="{{ round(max($b['h'], 0), 2) }}" rx="8" fill="url(#ib{{ $n }}g{{ $g }})"><title>{{ $tip }}</title></rect>
                                    @if ($fits)
                                        <text clip-path="url(#{{ $clip }})" x="{{ round($b['x'] + 10, 2) }}" y="{{ round($b['y'] + ($big ? 26 : 19), 2) }}" @class(['ib-box-name', 'is-big' => $big])>{{ \Illuminate\Support\Str::limit($name, $big ? (int) floor($chars * 0.75) : $chars, '…') }}</text>
                                        @if ($b['h'] >= 48)
                                            <text clip-path="url(#{{ $clip }})" x="{{ round($b['x'] + 10, 2) }}" y="{{ round($b['y'] + ($big ? 46 : 36), 2) }}" class="ib-box-value">{{ $short($b['value']) }} · {{ $b['share'] }}%</text>
                                        @endif
                                    @endif
                                </g>
                            @endforeach
                        </svg>
                    </div>
                @endforeach
            </div>

            <div class="ib-list-wrap">
                <table class="ui-list ib-list">
                    <caption class="sr-only">{{ __('inventory::board.bb.title') }}</caption>
                    <thead>
                        <tr>
                            @foreach (['name' => 'brand', 'items' => 'items', 'qty' => 'qty', 'value' => 'value', 'share' => 'share'] as $key => $word)
                                <th scope="col" data-sort-col="{{ $key }}" aria-sort="{{ $key === 'value' ? 'descending' : 'none' }}" @class(['num' => $key !== 'name'])>
                                    <button type="button" data-sort-key="{{ $key }}" @click="sortBy" aria-label="{{ __('inventory::board.bb.sort', ['col' => __('inventory::board.bb.'.$word)]) }}">{{ __('inventory::board.bb.'.$word) }}<x-ui.icon name="chevron_down" :size="14" /></button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody x-ref="body">
                        @foreach ($rows as $r)
                            <tr data-brand data-rank="{{ $loop->index }}" data-name="{{ mb_strtolower($r['name']) }}" data-items="{{ $r['items'] }}" data-qty="{{ $r['qty'] }}" data-value="{{ $r['value'] }}" data-share="{{ $r['share'] }}"
                                @class(['is-other' => $loop->index >= $start])>
                                <th scope="row">
                                    <span class="ib-brand">
                                        <svg class="ib-chip" viewBox="0 0 12 12" aria-hidden="true"><rect width="12" height="12" rx="3" fill="{{ $fill($loop->index) }}"></rect></svg>
                                        @if ($hrefs[$r['id']] !== '')
                                            <a href="{{ $hrefs[$r['id']] }}">{{ $r['name'] }}</a>
                                        @else
                                            <span>{{ $r['name'] }}</span>
                                        @endif
                                    </span>
                                </th>
                                <td class="num">{{ $r['items'] }}</td>
                                <td class="num">{{ \App\Modules\Inventory\Dashboard\BrandBook::qty($r['qty']) }}</td>
                                <td class="num"><b>{{ $short($r['value']) }}</b></td>
                                <td class="num">
                                    <span class="ib-share">
                                        <svg viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="6" rx="3" class="ib-share-track"></rect><rect width="{{ bccomp($r['share'], '1', 2) < 0 ? '1' : (bccomp($r['share'], '100', 2) > 0 ? '100' : $r['share']) }}" height="6" rx="3" fill="{{ $fill($loop->index) }}" class="ib-share-bar"></rect></svg>
                                        {{ $r['share'] }}%
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="ib-empty" x-ref="none" hidden>{{ __('inventory::board.bb.none_found') }}</p>
            </div>
            <p class="ib-shown" x-ref="shown" aria-live="polite" data-template="{{ __('inventory::board.bb.shown', ['shown' => ':shown', 'all' => ':all']) }}">{{ __('inventory::board.bb.shown', ['shown' => count($rows), 'all' => count($rows)]) }}</p>
        </div>
    @endif
</section>
