{{-- Beauty digital (D2) — the day, a free time from the one Core engine, then name and phone (the code comes next) --}}
@extends('beauty::digital.layout')

@section('title', $branch->name().' · '.$brand->name_en)

@section('page')
    @php($query = ['s' => array_map(fn ($s) => $s->public_id, $services), 'pro' => $women ? 'women' : $pro?->public_id, 'g' => array_map(fn ($g) => ['n' => $g['name'], 's' => $g['service']->public_id], $guests), 'gm' => $together ? 'together' : 'after'])
    <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ $branch->name() }}</h1>
        <ul class="space-y-1">
            @foreach ($services as $s)
                <li class="flex justify-between gap-3"><span>{{ app()->getLocale() === 'bn' && filled($s->name_bn) ? $s->name_bn : $s->name_en }}</span><span class="tabular-nums">{{ $profile->currency }} {{ \App\Core\Support\Money::format($prices[(int) $s->id] ?? '0', 2) }}</span></li>
            @endforeach
        </ul>
        <p class="text-(--color-ink-muted)">{{ $pro ? $pro->display_name : ($women ? __('beauty::booking.any_woman') : __('beauty::booking.anyone')) }}</p>
        @if ($guests !== [])
            {{-- plan row 32 - the people brought along, one service each, and how they are placed --}}
            <ul class="space-y-1 border-t border-(--color-border) pt-2" data-guests>
                @foreach ($guests as $g)
                    <li class="flex justify-between gap-3" data-guest><span>{{ $g['name'] }} · {{ app()->getLocale() === 'bn' && filled($g['service']->name_bn) ? $g['service']->name_bn : $g['service']->name_en }}</span><span class="tabular-nums">{{ $profile->currency }} {{ \App\Core\Support\Money::format($prices[(int) $g['service']->id] ?? '0', 2) }}</span></li>
                @endforeach
            </ul>
            <p class="text-(--color-ink-muted)" data-group-mode="{{ $together ? 'together' : 'after' }}">{{ __($together ? 'beauty::booking.group.together' : 'beauty::booking.group.after') }}</p>
        @endif
    </section>

    <nav aria-label="{{ __('beauty::booking.day') }}" class="flex gap-2 overflow-x-auto text-sm">
        @foreach ($days as $d)
            <a href="{{ route('beauty.public.book.times', [$brand->booking_slug, $branch->public_id, ...$query, 'day' => $d->toDateString()]) }}"
               @if ($d->isSameDay($day)) aria-current="date" @endif
               @class(['inline-flex min-h-8 shrink-0 items-center rounded-(--radius-field) border px-2 py-1 text-center', 'border-(--color-accent) font-semibold' => $d->isSameDay($day), 'border-(--color-border)' => ! $d->isSameDay($day)])>{{ $d->translatedFormat('D d M') }}</a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('beauty.public.book.hold', [$brand->booking_slug, $branch->public_id]) }}" class="space-y-4">
        @csrf
        @foreach ($services as $s)
            <input type="hidden" name="s[]" value="{{ $s->public_id }}">
        @endforeach
        <input type="hidden" name="pro" value="{{ $women ? 'women' : $pro?->public_id }}">
        @foreach ($guests as $i => $g)
            <input type="hidden" name="g[{{ $i }}][n]" value="{{ $g['name'] }}">
            <input type="hidden" name="g[{{ $i }}][s]" value="{{ $g['service']->public_id }}">
        @endforeach
        <input type="hidden" name="gm" value="{{ $together ? 'together' : 'after' }}">
        <div class="hidden" aria-hidden="true"><input type="text" name="website" value="" tabindex="-1" autocomplete="off"></div>
        <x-ui.errors />
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($starts === [])
                <h2 class="text-sm font-semibold">{{ __('beauty::booking.free_times') }}</h2>
                <p class="text-sm text-(--color-ink-muted)" data-no-times>{{ __('beauty::booking.no_times') }}</p>
            @else
                {{-- WCAG 2.2 1.3.1 - the times are one radio group with its name; 1.4.10 - three across on a narrow phone --}}
                <fieldset>
                <legend class="mb-2 text-sm font-semibold">{{ __('beauty::booking.free_times') }}</legend>
                @php($kinds = collect($offerOf)->groupBy('kind'))
                @if ($kinds->has('last_minute'))
                    <p class="mb-2 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-last-minute-note>{{ __('beauty::booking.last_minute.note', ['p' => \App\Core\Support\Money::format((string) $kinds['last_minute']->max('percent'), 0)]) }}</p>
                @endif
                @if ($kinds->has('off_peak'))
                    <p class="mb-2 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-off-peak-note>{{ __('beauty::booking.off_peak.note') }}</p>
                @endif
                <div class="grid grid-cols-3 gap-2 text-sm sm:grid-cols-4">
                    @foreach ($starts as $start)
                        <label class="flex min-h-8 items-center justify-center gap-1 rounded-(--radius-field) border border-(--color-border) py-1" data-start>
                            <input type="radio" name="starts" value="{{ $start['starts_at']->utc()->toIso8601String() }}" required>
                            {{ $start['starts_at']->setTimezone($profile->timezone ?: 'Asia/Dhaka')->format('H:i') }}
                            @php($o = $offerOf[$start['starts_at']->getTimestamp()] ?? null)
                            @if ($o !== null)
                                <span class="text-xs font-semibold text-(--color-success)" {{ $o['kind'] === 'off_peak' ? 'data-off-peak' : 'data-last-minute' }}>{{ __('beauty::booking.last_minute.tag', ['p' => \App\Core\Support\Money::format($o['percent'], 0)]) }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                </fieldset>
            @endif
        </section>
        @if ($starts !== [])
            <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <x-ui.field name="name" :label="__('beauty::booking.name')" maxlength="120" required autocomplete="name" />
                <x-ui.field name="phone" type="tel" :label="__('beauty::booking.phone')" maxlength="20" required autocomplete="tel" :hint="__('beauty::booking.phone_hint')" />
                <div class="space-y-2 text-sm" data-policy>
                    <h2 class="font-semibold">{{ __('beauty::booking.policy.title') }}</h2>
                    <ul class="list-disc space-y-1 ps-5 text-(--color-ink-muted)">
                        <li>{{ $policy['window_minutes'] === 0 ? __('beauty::booking.policy.window_any') : ($policy['window_hours'] !== null ? trans_choice('beauty::booking.policy.window_hours', $policy['window_hours'], ['n' => $policy['window_hours']]) : __('beauty::booking.policy.window_minutes', ['n' => $policy['window_minutes']])) }}</li>
                        @if ($policy['deposit_percent'] !== null)
                            <li>{{ __($policy['deposit_new_only'] ? 'beauty::booking.policy.deposit_new' : 'beauty::booking.policy.deposit', ['p' => $policy['deposit_percent']]) }}</li>
                        @endif
                    </ul>
                    <label class="flex min-h-6 items-start gap-2">
                        <input type="checkbox" name="policy" value="1" class="mt-0.5 size-5" required @checked(old('policy')) aria-describedby="policy-error">
                        <span>{{ __('beauty::booking.policy.accept') }}</span>
                    </label>
                    @error('policy')<p id="policy-error" role="alert" class="text-(--color-danger)">{{ $message }}</p>@enderror
                </div>
                <x-ui.button type="submit" tone="primary">{{ __('beauty::booking.hold') }}</x-ui.button>
            </section>
        @endif
    </form>
@endsection
