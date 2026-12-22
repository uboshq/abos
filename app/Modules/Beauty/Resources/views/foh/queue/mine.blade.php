{{-- ⭐ বিউটি — গ্রাহকের নিজের টোকেন, লগইন ছাড়া ([[QueueScreenController::mine()]]); ৩০ সেকেন্ডে নিজে ফেরে --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="30">
    <title>{{ __('beauty::foh.queue.mine_title') }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)" data-beauty-queue-mine>
    <main class="mx-auto max-w-md p-6 text-center">
        <h1 data-page-title class="mb-2 text-lg font-semibold">{{ __('beauty::foh.queue.mine_title') }}</h1>
        <p class="font-mono text-6xl font-semibold tabular-nums">{{ $ticket->token() }}</p>
        @if ($ahead === null)
            <p class="mt-4 text-(--color-ink-muted)">{{ __('beauty::foh.queue.mine_closed') }}</p>
        @elseif ($ticket->state === \App\Modules\Beauty\Models\QueueTicket::CALLED)
            <p class="mt-4 text-xl font-semibold">{{ __('beauty::foh.queue.mine_now') }} {{ $ticket->station }}</p>
        @else
            <p class="mt-4 text-xl">{{ __('beauty::foh.queue.mine_ahead', ['n' => $ahead]) }}</p>
            <p class="text-(--color-ink-muted)">{{ __('beauty::foh.queue.eta', ['n' => (int) $ticket->eta_min]) }}</p>
        @endif
        <p class="mt-6 text-sm text-(--color-ink-muted)">📱 {{ __('beauty::foh.queue.tv_sms') }}</p>
    </main>
</body>
</html>
