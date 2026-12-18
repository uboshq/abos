{{-- Beauty digital (D1) — one branch: services (price, minutes; clinical = request only) and who shows online --}}
@extends('beauty::digital.layout')

@section('title', $branch->name().' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 class="text-lg font-semibold">{{ $branch->name() }}</h1>
        <h2 class="text-sm font-semibold">{{ __('beauty::booking.services') }}</h2>
        @if ($services->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::booking.no_service') }}</p>
        @else
            <ul class="divide-y divide-(--color-border)">
                @foreach ($services as $row)
                    @php($s = $row['service'])
                    <li class="flex items-start justify-between gap-3 py-2" data-service="{{ $s->public_id }}">
                        <div class="min-w-0">
                            <p class="font-medium">{{ app()->getLocale() === 'bn' && filled($s->name_bn) ? $s->name_bn : $s->name_en }}</p>
                            <p class="text-xs text-(--color-ink-muted)">
                                {{ __('beauty::booking.minutes', ['n' => (int) $s->duration_min]) }}@if ($row['category']) · {{ $row['category'] }}@endif
                                @if ($row['request_only']) · <span data-request-only>{{ __('beauty::booking.request_only') }}</span>@endif
                            </p>
                        </div>
                        <p class="shrink-0 tabular-nums">{{ $profile->currency }} {{ \App\Core\Support\Money::format($row['price'], 2) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    @if ($professionals->isNotEmpty())
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-sm font-semibold">{{ __('beauty::booking.who') }}</h2>
            <ul class="flex flex-wrap gap-2 text-sm">
                <li class="rounded-(--radius-field) border border-(--color-border) px-2 py-1">{{ __('beauty::booking.anyone') }}</li>
                @foreach ($professionals as $p)
                    <li class="rounded-(--radius-field) border border-(--color-border) px-2 py-1" data-pro="{{ $p->public_id }}">{{ $p->display_name }}</li>
                @endforeach
            </ul>
        </section>
    @endif
    <p><a href="{{ route('beauty.public.book', $brand->booking_slug) }}" class="text-sm underline">{{ __('beauty::booking.other_branch') }}</a></p>
@endsection
