{{-- ⭐ D6ক — একটা পণ্যের প্রকাশিত রিভিউ (দোকানের পাতা; নাম কেবল প্রথম নাম + আদ্যক্ষর) --}}
@extends('commerce::storefront.layout')

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="font-semibold">{{ app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en }}</h2>
        @if ($summary)
            <p class="text-sm">{{ __('commerce::review.average', ['avg' => number_format($summary['avg'], 1), 'n' => $summary['count']]) }}</p>
        @endif
        @forelse ($reviews as $r)
            <article class="border-t border-(--color-border) pt-2">
                <p class="text-sm"><span aria-label="{{ __('commerce::review.stars', ['n' => $r->rating]) }}">{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }}</span>
                    · {{ $r->shownName() }} · <span class="text-(--color-ink-muted)">{{ __('commerce::review.verified') }}</span> · <span class="text-(--color-ink-muted)">{{ $r->created_at?->format('d M Y') }}</span></p>
                @if ($r->body)<p class="text-sm">{{ $r->body }}</p>@endif
                @if ($r->reply)<p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('commerce::review.shop_reply', ['shop' => $shop->name()]) }}: {{ $r->reply }}</p>@endif
            </article>
        @empty
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::review.none_public') }}</p>
        @endforelse
        {{ $reviews->links() }}
        <p><a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="text-sm underline">{{ __('commerce::review.back') }}</a></p>
    </section>
@endsection
