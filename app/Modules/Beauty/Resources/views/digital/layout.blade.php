{{-- Beauty digital (D1) — the brand's own public shell: no app menu, no inline JS (CSP); the accent is used only when it is a plain #rrggbb --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $brand->name_en)</title>
    <meta property="og:site_name" content="{{ $brand->name_en }}">
    <meta property="og:title" content="@yield('title', $brand->name_en)">
    <meta property="og:url" content="{{ url()->current() }}">
    @if (is_string($brand->accent) && preg_match('/^#[0-9a-fA-F]{6}$/', $brand->accent) === 1)
        <style data-brand-accent @nonce>:root { --color-accent: {{ $brand->accent }}; }</style>
    @endif
    {{-- D8 - the brand's app: its manifest, colour and worker (registered by a file, no inline script) --}}
    <link rel="manifest" href="{{ route('beauty.public.pwa.manifest', $brand->booking_slug) }}">
    <link rel="icon" type="image/svg+xml" href="{{ route('beauty.public.pwa.icon', $brand->booking_slug) }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $brand->name_en }}">
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
    <script src="{{ asset('beauty-pwa.js') }}" data-sw="/book/{{ $brand->booking_slug }}/sw.js" data-scope="/book/{{ $brand->booking_slug }}/" defer @nonce></script>
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)">
    <header class="border-b border-(--color-border) bg-(--color-surface-card)">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('beauty.public.book', $brand->booking_slug) }}" class="text-base font-semibold">{{ app()->getLocale() === 'bn' && filled($brand->name_bn) ? $brand->name_bn : $brand->name_en }}</a>
            @hasSection('header_right')
                @yield('header_right')
            @else
                <a href="{{ route('beauty.public.me', $brand->booking_slug) }}" class="text-sm underline" data-my-bookings>{{ __('beauty::portal.title') }}</a>
            @endif
        </div>
    </header>
    <main class="mx-auto max-w-3xl space-y-4 px-4 py-4">
        @yield('page')
    </main>
</body>
</html>
