{{-- ⭐ বিউটি — দিনের তালিকা, কাগজে ([[FrontDeskController::print()]]); ⛔ ফোন নম্বর কাগজে নয় (পড়ে থাকা কাগজে গ্রাহকের ফোন) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::foh.today.print') }} · {{ $day->format('d/m/Y') }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-beauty-day-list>
    <main class="mx-auto max-w-3xl p-6 text-sm">
        <h1 class="text-lg font-semibold">{{ $branchName }} · {{ __('beauty::foh.today.title') }} {{ $day->format('d/m/Y') }}</h1>
        <p class="mb-4 text-xs text-(--color-ink-muted)">{{ __('beauty::foh.today.printed_at', ['at' => now()->format('d/m/Y H:i')]) }}</p>

        <h2 class="mb-1 font-semibold">{{ __('beauty::foh.today.bookings') }} ({{ $bookings->count() }})</h2>
        <table class="ui-list mb-6 w-full">
            <thead><tr><th>{{ __('beauty::foh.today.time') }}</th><th>{{ __('beauty::foh.today.customer') }}</th><th>{{ __('beauty::foh.today.service') }}</th><th>{{ __('beauty::foh.today.who') }}</th><th>{{ __('beauty::foh.today.state') }}</th></tr></thead>
            <tbody>
                @foreach ($bookings as $b)
                    <tr>
                        <td class="tabular-nums">{{ $b['at']->format('H:i') }}</td>
                        <td>{{ $b['customer']?->name() ?? '—' }}</td>
                        <td>{{ collect($b['lines'])->pluck('service')->implode(' + ') }}</td>
                        <td>{{ collect($b['lines'])->map(fn ($l) => $l['pro'] ?? __('beauty::foh.today.any_pro'))->unique()->implode(', ') }}</td>
                        <td>{{ __('beauty::foh.today.state_is.'.$b['model']->state) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2 class="mb-1 font-semibold">{{ __('beauty::foh.today.walkins') }} ({{ $walkins->count() }})</h2>
        <table class="ui-list w-full">
            <tbody>
                @foreach ($walkins as $t)
                    <tr><td class="font-mono">{{ $t->token() }}</td><td>{{ $t->servicesText() }}</td><td>{{ $t->station }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </main>
</body>
</html>
