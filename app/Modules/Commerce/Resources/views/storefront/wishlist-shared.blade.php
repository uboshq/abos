{{--
    ⭐ E5 — শেয়ার করা পছন্দের তালিকা, লগইন ছাড়া ([[SavedCartController::shared()]])।
    ⛔ কেবল পণ্যের নাম, দাম, অবস্থা — যিনি শেয়ার করেছেন তাঁর নাম বা ফোন কখনো নয়; noindex।
--}}
@extends('commerce::storefront.layout')

@section('title', __('commerce::saved.shared_title').' · '.$shop->name())

@section('head')
    <meta name="robots" content="noindex, nofollow">
@endsection

@section('page')
    <section data-boxed data-wishlist-shared class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 class="text-lg font-semibold">{{ __('commerce::saved.shared_title') }}</h1>
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.shared_lead') }}</p>
        @forelse ($items as $item)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-(--color-border) pt-2">
                <p class="min-w-0 flex-1 truncate font-medium">{{ app()->getLocale() === 'bn' && filled($item['product']->name_bn) ? $item['product']->name_bn : $item['product']->name_en }}</p>
                <p class="tabular-nums">@if ($item['price'] !== null){{ $shop->currency }} {{ number_format((float) $item['price'], 2) }}@else — @endif</p>
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.state.'.$item['state']->value) }}</p>
            </div>
        @empty
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.shared_empty') }}</p>
        @endforelse
        <a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="inline-block font-medium underline">{{ __('commerce::saved.to_shop') }}</a>
    </section>
@endsection
