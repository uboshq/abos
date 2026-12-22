{{-- Beauty digital (D2) — the booking held in this browser: the phone code while it waits; then confirmed, or a request the branch confirms --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::booking.your_booking').' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('beauty::booking.your_booking') }} · {{ $branch->name() }}</h1>
        <p data-state="{{ $appointment->state }}">{{ __('beauty::booking.state.'.$appointment->state) }}</p>
        <ul class="space-y-1">
            @foreach ($lines as $l)
                <li class="flex justify-between gap-3">
                    <span>{{ \Carbon\CarbonImmutable::parse((string) $l->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz)->translatedFormat('D d M H:i') }} · {{ $names[$l->service_id]?->name_en }}@if (filled($l->guest_name) && filled($appointment->group_mode)) · <span data-line-guest>{{ $l->guest_name }}</span>@endif</span>
                    <span class="tabular-nums">{{ $profile->currency }} {{ \App\Core\Support\Money::format($l->price, 2) }}</span>
                </li>
            @endforeach
        </ul>
        @if ($appointment->last_minute_percent !== null)
            @if ($appointment->offer_kind === 'off_peak')
                <p class="text-(--color-success)" data-off-peak-given>{{ __('beauty::booking.off_peak.given', ['p' => \App\Core\Support\Money::format((string) $appointment->last_minute_percent, 0)]) }}</p>
            @else
                <p class="text-(--color-success)" data-last-minute-given>{{ __('beauty::booking.last_minute.given', ['p' => \App\Core\Support\Money::format((string) $appointment->last_minute_percent, 0)]) }}</p>
            @endif
        @endif
        @if ($waiting)
            <x-ui.errors />
            <form method="POST" action="{{ route('beauty.public.book.prove', [$brand->booking_slug, $branch->public_id, $appointment->public_id]) }}" class="space-y-2">
                @csrf
                <x-ui.field name="code" :label="__('beauty::booking.code')" inputmode="numeric" maxlength="6" required autocomplete="one-time-code" :hint="__('beauty::booking.code_hint')" />
                <x-ui.button type="submit" tone="primary">{{ __($requestOnly ? 'beauty::booking.send_request' : 'beauty::booking.confirm') }}</x-ui.button>
            </form>
        @elseif ($appointment->state === 'requested' && $appointment->customer_id !== null && $depositOwed && ! $requestOnly)
            <p class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-(--color-badge-warning-ink)" data-deposit-owed>{{ __('beauty::pay.deposit_note', ['amount' => $profile->currency.' '.\App\Core\Support\Money::format($appointment->deposit_due, 2)]) }}</p>
            @if (is_string($payToken))
                <p><a href="{{ route('beauty.public.pay', $payToken) }}" class="inline-flex min-h-6 items-center font-semibold underline" data-pay-deposit>{{ __('beauty::pay.pay_now') }}</a></p>
            @endif
        @elseif ($appointment->state === 'requested' && $appointment->customer_id !== null)
            <p class="rounded-(--radius-field) bg-(--color-badge-info-bg) px-3 py-2 text-(--color-badge-info-ink)" data-requested>{{ __('beauty::booking.requested_note') }}</p>
        @elseif ($appointment->state === 'confirmed')
            <p class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-confirmed>{{ __('beauty::booking.confirmed_note') }}</p>
        @else
            <p class="text-(--color-ink-muted)">{{ __('beauty::booking.lapsed_note') }}</p>
        @endif
        <p><a href="{{ route('beauty.public.book.branch', [$brand->booking_slug, $branch->public_id]) }}" class="inline-flex min-h-6 items-center underline">{{ __('beauty::booking.book_more') }}</a></p>
    </section>
@endsection
