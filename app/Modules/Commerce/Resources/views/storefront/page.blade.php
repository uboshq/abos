{{-- ⭐ দোকানের নিজের পাতা: Markdown-এর লেখা (HTML কাটা, [[ContentPage::html()]]) আর সাজানো পণ্য (দোকানের দেখানো দামে) --}}
@extends('commerce::storefront.layout')

@section('title', $page->title().' · '.$shop->name())

@section('head')
    @if (filled($page->seo_description))
        <meta name="description" content="{{ $page->seo_description }}">
    @endif
    <link rel="canonical" href="{{ route('commerce.storefront.page', [$shop->public_id, $page->slug]) }}">
@endsection

@section('page')
    <article data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 data-page-title class="text-xl font-semibold">{{ $page->title() }}</h1>
        <div class="space-y-2 text-sm">{!! $page->html() !!}</div>
    </article>

    @if ($items !== [])
        <section data-boxed aria-labelledby="page-products" class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="page-products" class="mb-2 text-lg font-semibold">{{ __('commerce::content.products') }}</h2>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($items as $line)
                    @php($product = $line['product'])
                    <li class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span class="min-w-0 truncate">
                            @if (isset($slugs[$product->id]))
                                <a href="{{ route('commerce.storefront.product', [$shop->public_id, $slugs[$product->id]]) }}" class="underline">{{ app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en }}</a>
                            @else
                                {{ app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en }}
                            @endif
                        </span>
                        <span class="shrink-0 tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format($line['price'], 2) }}@if ($shop->showsVatInside()) <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_tag') }}</span>@endif</span>
                        @if ($line['state']->value !== 'sold_out')
                            <a href="{{ route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id }}" class="shrink-0 underline">{{ __('commerce::checkout.page_buy') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
