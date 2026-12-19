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
        <h1 data-page-title class="text-lg font-semibold">{{ __('commerce::saved.shared_title') }}</h1>
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.shared_lead') }}</p>
        @forelse ($items as $item)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-(--color-border) pt-2">
                <p class="min-w-0 flex-1 truncate font-medium">{{ app()->getLocale() === 'bn' && filled($item['product']->name_bn) ? $item['product']->name_bn : $item['product']->name_en }}</p>
                <p class="tabular-nums">@if ($item['price'] !== null){{ $shop->currency }} {{ \App\Core\Support\Money::format($item['price'], 2) }}@else — @endif</p>
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.state.'.$item['state']->value) }}</p>
                {{-- ⭐ গ্যাপ ১৪ — কতটা উপহার এসেছে (কে দিলেন নয়) --}}
                @if (isset($given[(int) $item['product']->id]))
                    <p class="text-sm text-(--color-badge-success-ink)">{{ __('commerce::saved.given', ['n' => rtrim(rtrim($given[(int) $item['product']->id], '0'), '.')]) }}</p>
                @endif
            </div>
        @empty
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::saved.shared_empty') }}</p>
        @endforelse
        @if ($items !== [])
            {{-- ⭐ গ্যাপ ১৪ — এই তালিকার জন্য কেনা; দোকানে গিয়ে অর্ডার দিলে "দেওয়া হয়েছে"-তে জমে --}}
            <a href="{{ route('commerce.wishlist.give', [$shop->public_id, $token]) }}" class="inline-block font-medium underline">{{ __('commerce::saved.give') }}</a>
        @endif
        <a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="inline-block font-medium underline">{{ __('commerce::saved.to_shop') }}</a>
    </section>
@endsection
