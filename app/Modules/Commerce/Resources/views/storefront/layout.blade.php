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
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    {{-- Gap 83: OpenGraph + Twitter card for link previews; a page may set og_type / og_title / og_description / og_image. Not on an order's own page (its address holds the order's key) --}}
    @unless (isset($order))
        <meta property="og:site_name" content="{{ $shop->name() }}">
        <meta property="og:type" content="@yield('og_type', 'website')">
        <meta property="og:title" content="@yield('og_title', $shop->name())">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:locale" content="{{ app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US' }}">
        @hasSection('og_description')
            <meta property="og:description" content="@yield('og_description')">
        @endif
        @hasSection('og_image')
            <meta property="og:image" content="@yield('og_image')">
            <meta name="twitter:card" content="summary_large_image">
        @elseif ($shop->theme_banner_id || $shop->theme_logo_id)
            <meta property="og:image" content="{{ route('commerce.storefront.brand', [$shop->public_id, $shop->theme_banner_id ? 'banner' : 'logo']) }}">
            <meta name="twitter:card" content="{{ $shop->theme_banner_id ? 'summary_large_image' : 'summary' }}">
        @else
            <meta name="twitter:card" content="summary">
        @endif
    @endunless
    {{-- ⭐ গ্যাপ ৭৪ — দোকানের নিজের রং (কেবল সংখ্যা; nonce-ওয়ালা style, CSP অটুট) --}}
    @if (($themeCss = \App\Modules\Commerce\Services\ShopTheme::css($shop)) !== '')
        <style data-shop-theme @nonce>{{ $themeCss }}</style>
    @endif
    {{-- ⭐ D1 — দোকানের অ্যাপ (PWA): manifest, রং, আইকন আর worker (ফাইল থেকে নিবন্ধন, inline script নয়); অর্ডারের নিজের পাতায় নয় (/pay/… দোকানের scope-এর বাইরে) --}}
    @unless (isset($order))
        <link rel="manifest" href="{{ route('commerce.storefront.app.manifest', $shop->public_id) }}">
        <link rel="icon" type="image/svg+xml" href="{{ route('commerce.storefront.app.icon', $shop->public_id) }}">
        <link rel="apple-touch-icon" href="{{ route('commerce.storefront.app.icon', $shop->public_id) }}">
        <meta name="theme-color" content="{{ \App\Modules\Commerce\Http\Controllers\ShopAppController::shopColour($shop) ?? 'white' }}">
        <script src="{{ asset('commerce-pwa.js') }}" data-sw="/store/{{ $shop->public_id }}/sw.js" data-scope="/store/{{ $shop->public_id }}" defer @nonce></script>
    @endunless
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)">
    {{-- ⭐ গ্যাপ ২৩ — দোকানের ঘোষণার পট্টি, সময় ধরে ([[ShopNotices]]) --}}
    @php($shopNotices = app(\App\Modules\Commerce\Services\ShopNotices::class)->current($shop))
    @if ($shopNotices->isNotEmpty())
        <aside aria-label="{{ __('commerce::shop_notice.bar_label') }}">
            @foreach ($shopNotices as $notice)
                <p @class([
                    'px-4 py-2 text-center text-sm',
                    'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)' => $notice->tone === 'info',
                    'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)' => $notice->tone === 'success',
                    'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)' => $notice->tone === 'warning',
                ])>
                    @if ($notice->link_url)
                        <a href="{{ $notice->link_url }}" rel="noopener nofollow" class="underline">{{ $notice->text() }}</a>
                    @else
                        {{ $notice->text() }}
                    @endif
                </p>
            @endforeach
        </aside>
    @endif
    <header class="border-b border-(--color-border) bg-(--color-surface-card)">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="flex min-w-0 items-center gap-2 truncate font-semibold">
                @if ($shop->theme_logo_id)
                    <img src="{{ route('commerce.storefront.brand', [$shop->public_id, 'logo']) }}" alt="" data-shop-logo class="h-8 w-auto max-w-32 object-contain">
                @endif
                <span class="truncate">{{ $shop->name() }}</span>
            </a>
            {{-- ⭐ D5খ — ক্রেতার অ্যাকাউন্ট (ফোনে কোড দিয়ে লগইন) --}}
            <a href="{{ route('commerce.account.login', $shop->public_id) }}" class="shrink-0 text-sm underline">{{ __('commerce::account.my_account') }}</a>
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-5">
        <x-ui.errors />

        @yield('page')
    </main>

    {{-- ⭐ দোকানের পাদটীকা: নিজের পাতা (পাদটীকায় রাখা, প্রকাশিত) আর পিকআপের পাতা --}}
    @php($footerPages = \App\Modules\Commerce\Models\ContentPage::query()->where('storefront_id', $shop->id)->where('is_published', true)->where('in_footer', true)
        ->orderBy('sort')->orderBy('id')->limit(10)->get(['slug', 'title_en', 'title_bn']))
    <footer class="mx-auto max-w-3xl border-t border-(--color-border) px-4 py-4 text-sm">
        <nav aria-label="{{ __('commerce::content.footer') }}" class="flex flex-wrap gap-x-4 gap-y-1">
            @foreach ($footerPages as $fp)
                <a href="{{ route('commerce.storefront.page', [$shop->public_id, $fp->slug]) }}" class="underline">{{ $fp->title() }}</a>
            @endforeach
            <a href="{{ route('commerce.storefront.pickups', $shop->public_id) }}" class="underline">{{ __('commerce::pickup.title') }}</a>
        </nav>
    </footer>
    {{-- ⭐ গ্যাপ ৭৩ — দোকান আর তার নীতির পাতা সার্চের জন্য (JSON-LD চলে না, শুধু তথ্য — CSP-তে বাধা নেই) --}}
    <script type="application/ld+json" data-shop-ld @nonce>{!! json_encode(array_filter([
        // ⛔ জোড়া লেখা — একটানা লিখলে Blade-এর নিজের context নির্দেশ (Laravel 12) ধরে PHP বানাত, JSON-LD ভাঙত (rt22b)
        '@'.'context' => 'https://schema.org',
        '@type' => 'OnlineStore',
        'name' => $shop->name(),
        'url' => route('commerce.storefront.show', $shop->public_id),
        'logo' => $shop->theme_logo_id ? route('commerce.storefront.brand', [$shop->public_id, 'logo']) : null,
        'currenciesAccepted' => $shop->currency,
        'subjectOf' => $footerPages->map(fn ($fp) => ['@type' => 'WebPage', 'name' => $fp->title(), 'url' => route('commerce.storefront.page', [$shop->public_id, $fp->slug])])->values()->all() ?: null,
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</body>
</html>
