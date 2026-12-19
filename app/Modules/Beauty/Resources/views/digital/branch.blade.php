{{-- Beauty digital (D1) — one branch: services (price, minutes; clinical = request only) and who shows online --}}
@extends('beauty::digital.layout')

@section('title', $branch->name().' · '.$brand->name_en)

@section('page')
    <form method="GET" action="{{ route('beauty.public.book.times', [$brand->booking_slug, $branch->public_id]) }}" class="space-y-4">
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 class="text-lg font-semibold">{{ $branch->name() }}</h1>
        @if ($services->isEmpty())
            <h2 class="text-sm font-semibold">{{ __('beauty::booking.services') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::booking.no_service') }}</p>
        @else
            {{-- WCAG 2.2 1.3.1 - the services are one group with its name --}}
            <fieldset>
            <legend class="text-sm font-semibold">{{ __('beauty::booking.services') }}</legend>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($services as $row)
                    @php($s = $row['service'])
                    <li class="flex items-start justify-between gap-3 py-2" data-service="{{ $s->public_id }}">
                        <label class="flex min-w-0 items-start gap-2">
                            <input type="checkbox" name="s[]" value="{{ $s->public_id }}" class="mt-0.5 size-5">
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
            </fieldset>
        @endif
    </section>
    @if ($professionals->isNotEmpty())
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <fieldset>
            <legend class="mb-2 text-sm font-semibold">{{ __('beauty::booking.who') }}</legend>
            <ul class="flex flex-wrap gap-2 text-sm">
                <li><label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="pro" value="" checked> {{ __('beauty::booking.anyone') }}</label></li>
                @if ($hasWomen)
                    <li data-pro="women"><label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="pro" value="women"> {{ __('beauty::booking.any_woman') }}</label></li>
                @endif
                @foreach ($professionals as $p)
                    <li data-pro="{{ $p->public_id }}"><label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="pro" value="{{ $p->public_id }}"> {{ $p->display_name }}</label></li>
                @endforeach
            </ul>
            </fieldset>
        </section>
    @endif
    @if ($services->isNotEmpty())
        <x-ui.button type="submit" tone="primary">{{ __('beauty::booking.next') }}</x-ui.button>
    @endif
    </form>
    @if ($classes->isNotEmpty())
        <section data-boxed data-classes class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('beauty::booking.class.title') }}</h2>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($classes as $row)
                    <li class="flex items-center justify-between gap-3 py-2" data-class-row="{{ $row['class']->public_id }}">
                        <a href="{{ route('beauty.public.class', [$brand->booking_slug, $branch->public_id, $row['class']->public_id]) }}" class="inline-flex min-h-6 items-center font-medium underline">
                            {{ app()->getLocale() === 'bn' && filled($row['service']->name_bn) ? $row['service']->name_bn : $row['service']->name_en }}
                            · {{ \Carbon\CarbonImmutable::parse((string) $row['class']->getRawOriginal('starts_at'), 'UTC')->setTimezone($profile->timezone ?: 'Asia/Dhaka')->translatedFormat('D d M, H:i') }}
                        </a>
                        <span class="shrink-0 tabular-nums">{{ $row['left'] === 0 ? __('beauty::booking.class.full') : trans_choice('beauty::booking.class.left', $row['left'], ['n' => $row['left']]) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <p><a href="{{ route('beauty.public.book', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center text-sm underline">{{ __('beauty::booking.other_branch') }}</a></p>
@endsection
