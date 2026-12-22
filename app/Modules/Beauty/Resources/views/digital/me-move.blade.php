{{-- Beauty digital (D4) — a new time for the same services and professionals (free times from the one Core engine) --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::portal.new_time').' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('beauty::portal.new_time') }}</h1>
        <p class="text-(--color-ink-muted)">{{ __('beauty::portal.now_at', ['when' => \Carbon\CarbonImmutable::parse((string) $appointment->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz)->translatedFormat('D d M H:i')]) }} · {{ collect($lines[$appointment->id] ?? [])->map(fn ($l) => $names[$l->service_id]?->name_en)->filter()->implode(', ') }}</p>
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('beauty::booking.day') }}">
            @foreach ($days as $d)
                <a href="{{ route('beauty.public.me.move', [$brand->booking_slug, $appointment->public_id, 'day' => $d->toDateString()]) }}"
                   @if ($d->isSameDay($day)) aria-current="date" @endif
                   @class(['inline-flex min-h-8 items-center rounded-(--radius-field) border border-(--color-border) px-2 py-1', 'font-semibold' => $d->isSameDay($day)])>{{ $d->translatedFormat('D d M') }}</a>
            @endforeach
        </nav>
        <x-ui.errors />
        @if ($starts === [])
            <p class="text-(--color-ink-muted)" data-no-times>{{ __('beauty::booking.no_times') }}</p>
        @else
            <form method="POST" action="{{ route('beauty.public.me.move_to', [$brand->booking_slug, $appointment->public_id]) }}" class="space-y-2">
                @csrf
                <fieldset>
                <legend class="mb-2 font-semibold">{{ __('beauty::booking.free_times') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($starts as $s)
                        <label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1" data-start>
                            <input type="radio" name="starts" value="{{ $s->utc()->toIso8601String() }}" required>
                            <span>{{ $s->setTimezone($tz)->format('H:i') }}</span>
                        </label>
                    @endforeach
                </div>
                </fieldset>
                <x-ui.button type="submit" tone="primary">{{ __('beauty::portal.move_here') }}</x-ui.button>
            </form>
        @endif
        <p><a href="{{ route('beauty.public.me', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center underline">{{ __('beauty::portal.back') }}</a></p>
    </section>
@endsection
