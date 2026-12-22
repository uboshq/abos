{{-- Beauty digital (D1) — the brand's own public shell: no app menu, no inline JS (CSP); the accent is used only when it is a plain #rrggbb; :root:root so it beats the tokens.css default that loads after it --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $brand->name_en)</title>
    <meta property="og:site_name" content="{{ $brand->name_en }}">
    <meta property="og:title" content="@yield('title', $brand->name_en)">
    <meta property="og:url" content="{{ url()->current() }}">
    {{-- WCAG 2.2 1.4.11 - the brand accent only with 3:1 on white ([[AccentContrast]]) --}}
    @if (\App\Modules\Beauty\Services\Digital\AccentContrast::usable($brand->accent))
        <style data-brand-accent @nonce>:root:root { --color-accent: {{ $brand->accent }}; }</style>
    @endif
    {{-- D8 - the brand's app: its manifest, colour and worker (registered by a file, no inline script) --}}
    <link rel="manifest" href="{{ route('beauty.public.pwa.manifest', $brand->booking_slug) }}">
    <link rel="icon" type="image/svg+xml" href="{{ route('beauty.public.pwa.icon', $brand->booking_slug) }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $brand->name_en }}">
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
    <script src="{{ asset('beauty-pwa.js') }}" data-sw="/book/{{ $brand->booking_slug }}/sw.js" data-scope="/book/{{ $brand->booking_slug }}/" defer @nonce></script>
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)">
    {{-- WCAG 2.2 2.4.1 - a keyboard user skips the header --}}
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded-(--radius-field) focus:bg-(--color-surface-card) focus:px-3 focus:py-2" data-skip-link>{{ __('beauty::booking.skip_to_main') }}</a>
    <header class="border-b border-(--color-border) bg-(--color-surface-card)">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('beauty.public.book', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center text-base font-semibold">{{ app()->getLocale() === 'bn' && filled($brand->name_bn) ? $brand->name_bn : $brand->name_en }}</a>
            @hasSection('header_right')
                @yield('header_right')
            @else
                <a href="{{ route('beauty.public.me', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center text-sm underline" data-my-bookings>{{ __('beauty::portal.title') }}</a>
            @endif
        </div>
    </header>
    <main id="main" tabindex="-1" class="mx-auto max-w-3xl space-y-4 px-4 py-4">
        @yield('page')
    </main>
</body>
</html>
