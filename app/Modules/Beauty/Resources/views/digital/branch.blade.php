{{-- Beauty digital (D1) — one branch: services (price, minutes; clinical = request only) and who shows online --}}
@extends('beauty::digital.layout')

@section('title', $branch->name().' · '.$brand->name_en)

@section('page')
    <form method="GET" action="{{ route('beauty.public.book.times', [$brand->booking_slug, $branch->public_id]) }}" class="space-y-4">
    <x-ui.errors />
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
        {{-- plan row 32 - bring someone along on the same booking: a name and one service each (no script: a details box) --}}
        <details data-group class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm" @if (filled(old('g'))) open @endif>
            <summary class="min-h-6 cursor-pointer font-semibold">{{ __('beauty::booking.group.title') }}</summary>
            <p class="mt-2 text-(--color-ink-muted)">{{ __('beauty::booking.group.hint', ['n' => \App\Modules\Beauty\Services\Digital\WebBookings::MAX_GUESTS]) }}</p>
            @for ($i = 0; $i < \App\Modules\Beauty\Services\Digital\WebBookings::MAX_GUESTS; $i++)
                <fieldset class="mt-3 grid gap-2 sm:grid-cols-2" data-guest-row="{{ $i }}">
                    <legend class="mb-1 font-medium">{{ __('beauty::booking.group.person', ['n' => $i + 2]) }}</legend>
                    <label class="flex flex-col gap-1">
                        <span>{{ __('beauty::booking.group.name') }}</span>
                        <input type="text" name="g[{{ $i }}][n]" maxlength="80" autocomplete="off" class="min-h-8 rounded-(--radius-field) border border-(--color-border) px-2">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span>{{ __('beauty::booking.group.service') }}</span>
                        <select name="g[{{ $i }}][s]" class="min-h-8 rounded-(--radius-field) border border-(--color-border) px-2">
                            <option value="">{{ __('beauty::booking.group.none') }}</option>
                            @foreach ($services as $row)
                                <option value="{{ $row['service']->public_id }}">{{ app()->getLocale() === 'bn' && filled($row['service']->name_bn) ? $row['service']->name_bn : $row['service']->name_en }}</option>
                            @endforeach
                        </select>
                    </label>
                    @error('g.'.$i)<p role="alert" class="text-(--color-danger) sm:col-span-2">{{ $message }}</p>@enderror
                </fieldset>
            @endfor
            <fieldset class="mt-3">
                <legend class="mb-1 font-medium">{{ __('beauty::booking.group.when') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="gm" value="after" checked> {{ __('beauty::booking.group.after') }}</label>
                    <label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1"><input type="radio" name="gm" value="together"> {{ __('beauty::booking.group.together') }}</label>
                </div>
                <p class="mt-1 text-(--color-ink-muted)">{{ __('beauty::booking.group.together_hint') }}</p>
                @error('gm')<p role="alert" class="text-(--color-danger)">{{ $message }}</p>@enderror
            </fieldset>
        </details>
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
