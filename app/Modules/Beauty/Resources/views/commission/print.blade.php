{{-- ⭐ বিউটি কমিশন — বিবরণী কাগজে, দুই পক্ষের সইয়ের ঘরসহ ([[CommissionController::statement()]], ?print=1) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $professional->display_name }} · {{ __('beauty::commission.statement') }} {{ $period }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-commission-paper>
    <main class="mx-auto max-w-3xl p-6 text-sm">
        <h1 class="text-lg font-semibold">{{ $professional->display_name }} — {{ __('beauty::commission.statement') }} {{ $period }}</h1>
        <p class="mb-4 text-xs text-(--color-ink-muted)">{{ __('beauty::commission.engagement.'.($professional->engagement ?? 'staff')) }} · {{ __('beauty::commission.printed_at', ['at' => now()->format('d/m/Y H:i')]) }}</p>

        <table class="ui-list mb-6 w-full">
            <thead><tr><th>{{ __('beauty::commission.f.date') }}</th><th>{{ __('beauty::commission.f.source') }}</th><th>{{ __('beauty::commission.f.ref') }}</th><th class="num">{{ __('beauty::commission.f.base') }}</th><th class="num">{{ __('beauty::commission.f.amount') }}</th><th>{{ __('beauty::commission.f.state') }}</th></tr></thead>
            <tbody>
                @foreach ($lines as $l)
                    <tr>
                        <td class="tabular-nums">{{ $l->created_at?->format('d/m/Y') }}</td>
                        <td>{{ __('beauty::commission.source.'.$l->source) }}</td>
                        <td>{{ $l->source_ref }}</td>
                        <td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) $l->base) }}</td>
                        <td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) $l->amount) }}</td>
                        <td>{{ __('beauty::commission.state.'.$l->state) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="font-semibold"><td colspan="3">{{ __('beauty::commission.f.total') }}</td><td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) ($grand['base'] ?? '0')) }}</td><td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) ($grand['amount'] ?? '0')) }}</td><td></td></tr></tfoot>
        </table>

        <div class="mt-16 grid grid-cols-2 gap-12" data-commission-signatures>
            <p class="border-t border-(--color-border) pt-2 text-center">{{ __('beauty::commission.sign_staff') }}</p>
            <p class="border-t border-(--color-border) pt-2 text-center">{{ __('beauty::commission.sign_shop') }}</p>
        </div>
    </main>
</body>
</html>
