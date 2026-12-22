{{-- D1 PWA — the shop app's offline page: the only page its worker keeps on the phone; nothing personal on it --}}
@extends('commerce::storefront.layout')

@section('title', __('commerce::pwa.offline_title').' · '.$shop->name())

@section('head')
    <meta name="robots" content="noindex, nofollow">
@endsection

@section('page')
    <section data-offline class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('commerce::pwa.offline_title') }}</h1>
        <p class="text-(--color-ink-muted)">{{ __('commerce::pwa.offline_note') }}</p>
        <p><a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="inline-flex min-h-6 items-center underline">{{ __('commerce::pwa.try_again') }}</a></p>
    </section>
@endsection
