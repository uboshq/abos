{{-- Beauty plan row 10 online - one class: seats left, name + phone, the code, the seat ([[ClassPageController]]) --}}
@extends('beauty::digital.layout')

@php
    $c = $offer['class'];
    $s = $offer['service'];
    $tz = $profile->timezone ?: 'Asia/Dhaka';
    $at = \Carbon\CarbonImmutable::parse((string) $c->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz);
    $title = app()->getLocale() === 'bn' && filled($s->name_bn) ? $s->name_bn : $s->name_en;
@endphp

@section('title', $title.' · '.$brand->name_en)

@section('page')
    <section data-boxed data-class="{{ $c->public_id }}" class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ $title }} · {{ $branch->name() }}</h1>
        <p>{{ $at->translatedFormat('D d M, H:i') }}@if ($offer['teacher']) · {{ $offer['teacher'] }}@endif</p>
        <p class="tabular-nums">{{ $profile->currency }} {{ \App\Core\Support\Money::format((string) $c->price, 2) }}</p>
        <p data-seats-left="{{ $offer['left'] }}" @class(['font-semibold', 'text-(--color-danger)' => $offer['left'] === 0])>
            {{ $offer['left'] === 0 ? __('beauty::booking.class.full') : trans_choice('beauty::booking.class.left', $offer['left'], ['n' => $offer['left']]) }}
        </p>
    </section>

    <x-ui.errors />
    @if ($asked)
        <form method="POST" action="{{ route('beauty.public.class.prove', [$brand->booking_slug, $branch->public_id, $c->public_id]) }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-class-code>
            @csrf
            <x-ui.field name="code" :label="__('beauty::booking.code')" inputmode="numeric" maxlength="6" required autocomplete="one-time-code" :hint="__('beauty::booking.class.code_hint')" />
            <x-ui.button type="submit" tone="primary">{{ __('beauty::booking.class.take') }}</x-ui.button>
        </form>
    @elseif ($offer['left'] > 0)
        <form method="POST" action="{{ route('beauty.public.class.ask', [$brand->booking_slug, $branch->public_id, $c->public_id]) }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-class-ask>
            @csrf
            <div class="hidden" aria-hidden="true"><input type="text" name="website" value="" tabindex="-1" autocomplete="off"></div>
            <x-ui.field name="name" :label="__('beauty::booking.name')" maxlength="120" required autocomplete="name" />
            <x-ui.field name="phone" type="tel" :label="__('beauty::booking.phone')" maxlength="20" required autocomplete="tel" :hint="__('beauty::booking.phone_hint')" />
            <div class="space-y-2 text-sm" data-policy>
                <p class="text-(--color-ink-muted)">{{ $policy['window'] === 0 ? __('beauty::booking.policy.window_any') : __('beauty::booking.policy.window_minutes', ['n' => $policy['window']]) }}</p>
                <label class="flex min-h-6 items-start gap-2">
                    <input type="checkbox" name="policy" value="1" class="mt-0.5 size-5" required @checked(old('policy'))>
                    <span>{{ __('beauty::booking.policy.accept') }}</span>
                </label>
            </div>
            <x-ui.button type="submit" tone="primary">{{ __('beauty::booking.class.send_code') }}</x-ui.button>
        </form>
    @endif
    <p><a href="{{ route('beauty.public.book.branch', [$brand->booking_slug, $branch->public_id]) }}" class="inline-flex min-h-6 items-center text-sm underline">{{ __('beauty::booking.class.back') }}</a></p>
@endsection
