{{-- ⭐ বিউটি — দরজার QR থেকে নিজে টোকেন, লগইন ছাড়া ([[QueueScreenController::joinForm()]]) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::foh.queue.join_title') }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)" data-beauty-queue-join>
    <main class="mx-auto max-w-md p-6">
        <h1 data-page-title class="mb-1 text-2xl font-semibold">{{ __('beauty::foh.queue.join_title') }}</h1>
        <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('beauty::foh.queue.join_hint') }}</p>
        <form method="POST" action="{{ $action }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @csrf
            <x-ui.field name="name" :label="__('beauty::foh.queue.name')" required />
            <x-ui.field name="phone" :label="__('beauty::foh.queue.phone')" inputmode="tel" required />
            <x-ui.field name="services" :label="__('beauty::foh.queue.services')" :hint="__('beauty::foh.queue.services_hint')" />
            <x-ui.button type="submit">{{ __('beauty::foh.queue.join') }}</x-ui.button>
        </form>
    </main>
</body>
</html>
