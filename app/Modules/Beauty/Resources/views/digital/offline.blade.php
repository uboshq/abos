{{-- Beauty digital (D8) — the brand app's offline page: the only page its worker keeps; nothing personal on it --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::pwa.offline_title').' · '.$brand->name_en)

@section('page')
    <section data-boxed data-offline class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('beauty::pwa.offline_title') }}</h1>
        <p class="text-(--color-ink-muted)">{{ __('beauty::pwa.offline_note') }}</p>
        <p><a href="{{ route('beauty.public.app', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center underline">{{ __('beauty::pwa.try_again') }}</a></p>
    </section>
@endsection
