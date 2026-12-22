{{-- Gap 79: the shop's browse / search page — filters in the address (shareable), 24 a page; ordering stays on the shop page --}}
@extends('commerce::storefront.layout')

@section('title', __('commerce::browse.title').' · '.$shop->name())

@section('head')
    <link rel="canonical" href="{{ route('commerce.storefront.browse', $shop->public_id) }}">
@endsection

@section('page')
    <form method="GET" action="{{ route('commerce.storefront.browse', $shop->public_id) }}" role="search" aria-label="{{ __('commerce::checkout.find.label') }}"
          class="mb-4 flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <x-ui.field name="q" type="search" :label="__('commerce::checkout.find.q')" :value="$find['q']" maxlength="80" />
        @if ($brands !== [])
            <x-ui.select name="brand" :label="__('commerce::checkout.find.brand')" :options="['' => __('commerce::checkout.find.any')] + array_combine($brands, $brands)" :selected="$find['brand'] ?? ''" />
        @endif
        @if ($categories !== [])
            <x-ui.select name="category" :label="__('commerce::checkout.find.category')" :options="['' => __('commerce::checkout.find.any')] + $categories" :selected="$find['category'] ?? ''" />
        @endif
        @if ($optionNames !== [])
            <x-ui.select name="option" :label="__('commerce::browse.option')" :options="['' => __('commerce::checkout.find.any')] + array_combine($optionNames, $optionNames)" :selected="$find['option'] ?? ''" />
        @endif
        <x-ui.field name="min" type="number" step="0.01" min="0" :label="__('commerce::checkout.find.min')" :value="$find['min']" />
        <x-ui.field name="max" type="number" step="0.01" min="0" :label="__('commerce::checkout.find.max')" :value="$find['max']" />
        <x-ui.select name="sort" :label="__('commerce::checkout.find.sort')" :selected="$find['sort'] ?? 'name'"
                     :options="collect(['name', 'price_low', 'price_high', 'newest'])->mapWithKeys(fn ($k) => [$k => __('commerce::checkout.find.sorts.'.$k)])->all()" />
        <label class="flex items-center gap-2">
            <input type="checkbox" name="in_stock" value="1" class="size-4" @checked($find['in_stock'])>
            {{ __('commerce::checkout.find.in_stock') }}
        </label>
        <x-ui.button type="submit" tone="secondary">{{ __('commerce::checkout.find.go') }}</x-ui.button>
        <a href="{{ route('commerce.storefront.browse', $shop->public_id) }}" class="underline">{{ __('commerce::checkout.find.clear') }}</a>
        <p role="status" class="w-full text-(--color-ink-muted)" data-browse-count>{{ __('commerce::checkout.find.count', ['n' => $lines->total(), 'of' => $shelfCount]) }}</p>
    </form>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 data-page-title class="mb-3 text-base font-semibold">{{ __('commerce::browse.title') }}</h1>
        @if ($lines->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::browse.none') }}</p>
        @else
            <ul class="divide-y divide-(--color-border)">
                @foreach ($lines as $line)
                    @php($product = $line['product'])
                    @php($name = app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en)
                    @php($pic = $product->primary_image_id ? route('commerce.storefront.image', [$shop->public_id, $product->id]) : (isset($pics[$product->id]) ? route('commerce.storefront.photo', [$shop->public_id, $product->id, $pics[$product->id]]) : null))
                    @php($href = isset($pages[$product->id]) ? route('commerce.storefront.product', [$shop->public_id, $pages[$product->id]]) : route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id)
                    <li class="flex items-center gap-3 py-2" data-browse-row="{{ $product->id }}">
                        @if ($pic)
                            <img src="{{ $pic }}" alt="" loading="lazy" class="size-12 shrink-0 rounded-(--radius-field) border border-(--color-border) object-cover">
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium"><a href="{{ $href }}" class="hover:underline">{{ $name }}</a></p>
                            @if (isset($ratings[$product->id]))
                                <a href="{{ route('commerce.storefront.reviews', [$shop->public_id, $product->id]) }}" class="text-xs underline">{{ __('commerce::review.line', ['avg' => number_format($ratings[$product->id]['avg'], 1), 'n' => $ratings[$product->id]['count']]) }}</a>
                            @endif
                            <p class="text-sm tabular-nums text-(--color-ink-muted)">
                                {{ $shop->currency }} {{ \App\Core\Support\Money::format($line['price'], 2) }}
                                @if ($line['state']->value === 'sold_out')
                                    · <span class="text-(--color-badge-danger-ink)">{{ __('commerce::checkout.sold_out') }}</span>
                                @elseif ($line['state']->isAdvance())
                                    · <span class="text-(--color-badge-info-ink)">{{ __('commerce::advance.badge.'.$line['state']->value) }}</span>
                                @endif
                            </p>
                        </div>
                        @if ($line['state']->value !== 'sold_out')
                            <a href="{{ route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id }}" class="shrink-0 text-sm underline">{{ __('commerce::browse.to_order') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $lines->links() }}</div>
        @endif
        <p class="mt-3"><a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="text-sm underline">{{ __('commerce::browse.back') }}</a></p>
    </section>
@endsection
