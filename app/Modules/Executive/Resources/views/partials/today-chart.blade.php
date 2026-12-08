{{-- ⓘ মালিকের কেন্দ্রের একটা চার্ট-কার্ড — মডিউলের বোর্ডের ([[dashboard.viz-board]]) একই ছাঁচ, নিজের রূপের মাপে --}}
@php($svg = \App\Core\Dashboard\Viz\Svg::render($card['kind'], $card['data'], 1.2))
<section class="viz-card" data-viz-card="{{ $card['kind'] }}" data-chart="{{ $card['kind'] }}">
    <header class="viz-head">
        <h2 title="{{ $card['title'] }}">{{ $card['title'] }}</h2>
        @if ($card['value'] !== '')
            <b class="num">{{ $card['value'] }}</b>
        @endif
    </header>
    @if ($card['sub'] !== '')
        <p class="viz-sub" title="{{ $card['sub'] }}">{{ $card['sub'] }}</p>
    @endif
    @if ($svg === null)
        <div class="viz-empty" data-viz-empty>{{ __('core.viz.empty') }}</div>
    @else
        <div class="viz-plot" role="img" aria-label="{{ $card['title'] }}{{ $card['value'] !== '' ? ': '.$card['value'] : '' }}">{!! str_replace('role="img"', 'aria-hidden="true"', $svg) !!}</div>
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
    @endif
</section>
