{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — ক্রস-রিডেম্পশনের বিবরণী কাগজে, দুই কোম্পানির সইয়ের ঘরসহ (?print=1) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::franchise.xr.statement') }} {{ $statement }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-redemption-paper>
    <main class="mx-auto max-w-3xl p-6 text-sm">
        <h1 data-page-title class="text-lg font-semibold">{{ __('beauty::franchise.xr.statement') }} {{ $statement }}</h1>
        <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.xr.f.period') }}: {{ $period }} · {{ __('beauty::franchise.xr.printed_at', ['at' => now()->format('d/m/Y H:i')]) }}</p>
        <div class="my-4 grid grid-cols-2 gap-6">
            <p><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.xr.from') }}</span><br><span class="font-medium">{{ $company?->name_bn ?: $company?->name_en }}</span></p>
            <p><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.xr.to') }}</span><br><span class="font-medium">{{ $partner?->name_bn ?: $partner?->name_en }}</span></p>
        </div>

        @include('beauty::franchise.partials.redemption-rows')

        <div class="mt-16 grid grid-cols-2 gap-12" data-redemption-signatures>
            <p class="border-t border-(--color-border) pt-2 text-center">{{ __('beauty::franchise.xr.sign_from') }}</p>
            <p class="border-t border-(--color-border) pt-2 text-center">{{ __('beauty::franchise.xr.sign_to') }}</p>
        </div>
    </main>
</body>
</html>
