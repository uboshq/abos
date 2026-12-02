@props(['menu' => [], 'region'])

{{-- ⭐ লিকুইড গ্লাস — পুরো পর্দার পিছনের ছবি আর কাচের বাঁকানো আলো (SVG লেন্স); মালিক, ২ ডিসেম্বর ২০২৬ ([[glass-look.css]]).
     ⓘ ছবি শুরুতে "বেগুনি (iPhone)"; হালকা ছবিতে (`light`) লেখা কালো হয় — iOS-এর মতো। --}}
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

