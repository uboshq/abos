{{-- Beauty digital (D4) — sign in to the customer's own page with a phone code; the same answer whether the phone is known or not --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::portal.title').' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('beauty::portal.sign_in') }}</h1>
        @if (session('status'))
            <p class="rounded-(--radius-field) bg-(--color-badge-info-bg) px-3 py-2 text-(--color-badge-info-ink)" role="status" data-status>{{ session('status') }}</p>
        @endif
        <x-ui.errors />
        <form method="POST" action="{{ route('beauty.public.me.ask', $brand->booking_slug) }}" class="space-y-2" data-ask-code>
            @csrf
            <x-ui.field name="phone" :label="__('beauty::booking.phone')" inputmode="tel" autocomplete="tel" maxlength="20" required :value="old('phone', $asked)" :hint="__('beauty::portal.phone_hint')" />
            <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
            <x-ui.button type="submit" :tone="is_string($asked) ? 'secondary' : 'primary'">{{ __(is_string($asked) ? 'beauty::portal.send_again' : 'beauty::portal.send_code') }}</x-ui.button>
        </form>
        @if (is_string($asked))
            <form method="POST" action="{{ route('beauty.public.me.prove', $brand->booking_slug) }}" class="space-y-2" data-prove-code>
                @csrf
                <x-ui.field name="code" :label="__('beauty::booking.code')" inputmode="numeric" maxlength="6" required autocomplete="one-time-code" />
                <x-ui.button type="submit" tone="primary">{{ __('beauty::portal.open') }}</x-ui.button>
            </form>
        @endif
    </section>
@endsection
