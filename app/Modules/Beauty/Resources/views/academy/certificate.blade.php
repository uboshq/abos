{{-- ⭐ বিউটি একাডেমি — সার্টিফিকেট, কাগজে ([[AcademyController::certificate()]]) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::academy.certificate') }} {{ $enrolment->certificate_no }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-academy-certificate>
    <main class="mx-auto max-w-3xl p-10 text-center">
        <p class="text-sm text-(--color-ink-muted)">{{ $company?->name_bn ?: $company?->name_en }}</p>
        <h1 data-page-title class="mt-4 text-3xl font-semibold">{{ __('beauty::academy.certificate') }}</h1>
        <p class="mt-8">{{ __('beauty::academy.cert_line') }}</p>
        <p class="mt-2 text-2xl font-semibold">{{ $enrolment->student?->name }}</p>
        <p class="mt-2">{{ __('beauty::academy.cert_done') }}</p>
        <p class="mt-2 text-xl font-semibold">{{ $batch->course?->name }}</p>
        <p class="mt-1 text-sm">{{ $batch->name }} · {{ $batch->starts_on?->format('d/m/Y') }} – {{ $batch->ends_on?->format('d/m/Y') ?? $enrolment->certified_on?->format('d/m/Y') }}@if ($batch->course?->hours) · {{ __('beauty::academy.cert_hours', ['n' => $batch->course->hours]) }}@endif</p>
        <div class="mt-16 flex items-end justify-between text-sm">
            <p class="text-start">{{ __('beauty::academy.f.certificate_no') }}: {{ $enrolment->certificate_no }}<br>{{ __('beauty::academy.f.date') }}: {{ $enrolment->certified_on?->format('d/m/Y') }}</p>
            <p class="border-t border-(--color-border) px-8 pt-2">{{ __('beauty::academy.cert_sign') }}</p>
        </div>
    </main>
</body>
</html>
