{{-- ⭐ বিউটি — কোটেশন, ছাপার কাগজ ([[QuoteController::paper()]]); মেনু নেই --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::quote.paper_title') }} · {{ $quote->number }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)">
    <main class="mx-auto max-w-3xl p-6">
        @include('beauty::foh.quote._paper')
        <p class="mt-4 text-xs text-(--color-ink-muted)">{{ __('beauty::quote.printed_at', ['at' => now()->format('d/m/Y H:i')]) }}</p>
    </main>
</body>
</html>
