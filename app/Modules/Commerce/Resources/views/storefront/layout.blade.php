{{--
    খোলা দোকানের নিজের খোল (D2-২, 18 Dec 2026)।
    ⓘ অ্যাপের শেল নয় — ক্রেতার মেনু, কোম্পানি বাছাই বা ঘণ্টা লাগে না ([[sales::portal.layout]]-এর একই কারণ)।
    ⛔ কোনো inline JS নেই (CSP) — ফর্ম সাধারণ HTML, যাচাই সার্ভারে।
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($shop->noindex || isset($order))
        <meta name="robots" content="noindex, nofollow">
    @endif
    <title>@yield('title', $shop->name())</title>
    @yield('head')
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)">
    <header class="border-b border-(--color-border) bg-(--color-surface-card)">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="truncate font-semibold">{{ $shop->name() }}</a>
            {{-- ⭐ D5খ — ক্রেতার অ্যাকাউন্ট (ফোনে কোড দিয়ে লগইন) --}}
            <a href="{{ route('commerce.account.login', $shop->public_id) }}" class="shrink-0 text-sm underline">{{ __('commerce::account.my_account') }}</a>
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-5">
        <x-ui.errors />

        @yield('page')
    </main>
</body>
</html>
