{{-- Beauty digital (D1) — one branch: services (price, minutes; clinical = request only) and who shows online --}}
@extends('beauty::digital.layout')

@section('title', $branch->name().' · '.$brand->name_en)

@section('page')
    <form method="GET" action="{{ route('beauty.public.book.times', [$brand->booking_slug, $branch->public_id]) }}" class="space-y-4">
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
                        <label class="flex min-w-0 items-start gap-2">
                            <input type="checkbox" name="s[]" value="{{ $s->public_id }}" class="mt-1 size-4">
                            <span class="min-w-0">
                            <span class="block font-medium">{{ app()->getLocale() === 'bn' && filled($s->name_bn) ? $s->name_bn : $s->name_en }}</span>
                            <span class="block text-xs text-(--color-ink-muted)">
                                {{ __('beauty::booking.minutes', ['n' => (int) $s->duration_min]) }}@if ($row['category']) · {{ $row['category'] }}@endif
                                @if ($row['request_only']) · <span data-request-only>{{ __('beauty::booking.request_only') }}</span>@endif
                            </span>
                            </span>
                        </label>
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
                <li><label class="flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="pro" value="" checked> {{ __('beauty::booking.anyone') }}</label></li>
                @if ($hasWomen)
                    <li data-pro="women"><label class="flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="pro" value="women"> {{ __('beauty::booking.any_woman') }}</label></li>
                @endif
                @foreach ($professionals as $p)
                    <li data-pro="{{ $p->public_id }}"><label class="flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="pro" value="{{ $p->public_id }}"> {{ $p->display_name }}</label></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($services->isNotEmpty())
        <x-ui.button type="submit" tone="primary">{{ __('beauty::booking.next') }}</x-ui.button>
    @endif
    </form>
    <p><a href="{{ route('beauty.public.book', $brand->booking_slug) }}" class="text-sm underline">{{ __('beauty::booking.other_branch') }}</a></p>
@endsection
