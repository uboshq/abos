{{-- Beauty digital (D4) — the customer's own page: bookings to come (cancel / new time inside the branch's window), recent ones, and balances from the one Prepaid engine --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::portal.title').' · '.$brand->name_en)

@section('header_right')
    <form method="POST" action="{{ route('beauty.public.me.sign_out', $brand->booking_slug) }}">
        @csrf
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::portal.sign_out') }}</x-ui.button>
    </form>
@endsection

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('beauty::portal.hello', ['name' => $customer->name_en]) }}</h1>
        @if (session('status'))
            <p class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-status>{{ session('status') }}</p>
        @endif
        <x-ui.errors />

        <h2 class="font-semibold">{{ __('beauty::portal.upcoming') }}</h2>
        @forelse ($upcoming as $a)
            @include('beauty::digital.me-booking', ['a' => $a, 'canChange' => (bool) ($changeable[$a->id] ?? false)])
        @empty
            <p class="text-(--color-ink-muted)" data-no-upcoming>{{ __('beauty::portal.no_upcoming') }}</p>
        @endforelse
        <p class="flex flex-wrap gap-4">
            <a href="{{ route('beauty.public.book', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center underline">{{ __('beauty::booking.book_more') }}</a>
            <a href="{{ route('beauty.public.me.shop', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center underline" data-shop-link>{{ __('beauty::shop.title') }}</a>
        </p>
    </section>

    <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm" data-balances>
        <h2 class="font-semibold">{{ __('beauty::portal.balances') }}</h2>
        <ul class="space-y-1">
            @foreach ($balances['holdings'] as $h)
                <li class="flex justify-between gap-3" data-holding="{{ $h->kind }}">
                    <span>{{ __('beauty::portal.kind.'.$h->kind) }} · {{ $h->label ?? '' }}@if ($h->expiresOn) · {{ __('beauty::portal.until', ['date' => $h->expiresOn->format('d/m/Y')]) }}@endif</span>
                    <span class="tabular-nums">
                        @if ($h->kind === 'package')
                            {{ __('beauty::portal.sessions_left', ['left' => $h->unitsLeft, 'total' => $h->unitsTotal]) }}
                        @elseif ($h->kind === 'wallet')
                            {{ \App\Core\Support\Money::format($h->left(), 2) }}
                        @else
                            {{ __('beauty::portal.state.'.$h->state) }}
                        @endif
                    </span>
                </li>
            @endforeach
            <li class="flex justify-between gap-3" data-gift-cards><span>{{ __('beauty::portal.gift_cards') }}</span><span class="tabular-nums">{{ \App\Core\Support\Money::format($balances['gift_cards'], 2) }}</span></li>
            <li class="flex justify-between gap-3" data-points><span>{{ __('beauty::portal.points') }}</span><span class="tabular-nums">{{ $balances['points'] }} ({{ \App\Core\Support\Money::format($balances['points_worth'], 2) }})</span></li>
        </ul>
    </section>

    @if ($past->isNotEmpty())
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('beauty::portal.past') }}</h2>
            @foreach ($past as $a)
                @include('beauty::digital.me-booking', ['a' => $a, 'canChange' => false])
            @endforeach
        </section>
    @endif
@endsection
