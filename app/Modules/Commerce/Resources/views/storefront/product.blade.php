{{-- ⭐ E1 — পণ্যের নিজের পাতা: শিরোনাম, বিবরণ, দাম, অবস্থা, রিভিউ; সার্চের জন্য শিরোনাম/বিবরণ/canonical আর JSON-LD (চলে না, শুধু তথ্য — CSP-তে বাধা নেই) --}}
@extends('commerce::storefront.layout')

@section('title', ($page->seo_title ?: (app()->getLocale() === 'bn' && filled($page->title_bn) ? $page->title_bn : $page->title_en)).' · '.$shop->name())

{{-- Gap 83: link previews for this product --}}
@section('og_type', 'product')
@section('og_title', app()->getLocale() === 'bn' && filled($page->title_bn) ? $page->title_bn : $page->title_en)
@if (filled($page->seo_description))
    @section('og_description', $page->seo_description)
@endif
@if ($line['product']->primary_image_id)
    @section('og_image', route('commerce.storefront.image', [$shop->public_id, $line['product']->id]))
@elseif ($photos !== [])
    @section('og_image', route('commerce.storefront.photo', [$shop->public_id, $line['product']->id, $photos[0]]))
@endif

@section('head')
    <meta property="product:price:amount" content="{{ \App\Core\Support\Money::round($line['price'], 2) }}">
    <meta property="product:price:currency" content="{{ $shop->currency }}">
    @if (filled($page->seo_description))
        <meta name="description" content="{{ $page->seo_description }}">
    @endif
    <link rel="canonical" href="{{ route('commerce.storefront.product', [$shop->public_id, $page->slug]) }}">
    <script type="application/ld+json" @nonce>{!! json_encode(array_filter([
        // ⛔ জোড়া লেখা — একটানা লিখলে Blade-এর নিজের context নির্দেশ (Laravel 12) ধরে PHP বানাত, JSON-LD ভাঙত (rt22b)
        '@'.'context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $page->title_en,
        'sku' => $line['product']->code,
        'description' => $page->seo_description ?: null,
        'image' => array_values(array_filter([
            $line['product']->primary_image_id ? route('commerce.storefront.image', [$shop->public_id, $line['product']->id]) : null,
            ...array_map(fn ($pid) => route('commerce.storefront.photo', [$shop->public_id, $line['product']->id, $pid]), $photos),
        ])) ?: null,
        'aggregateRating' => $summary ? ['@type' => 'AggregateRating', 'ratingValue' => round($summary['avg'], 1), 'reviewCount' => $summary['count']] : null,
        'offers' => [
            '@type' => 'Offer',
            'price' => \App\Core\Support\Money::round($line['price'], 2),
            'priceCurrency' => $shop->currency,
            'availability' => match ($line['state']->value) { 'sold_out' => 'https://schema.org/OutOfStock', 'preorder' => 'https://schema.org/PreOrder', 'backorder' => 'https://schema.org/BackOrder', default => 'https://schema.org/InStock' },
            'url' => route('commerce.storefront.product', [$shop->public_id, $page->slug]),
        ],
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection

@section('page')
    @php($product = $line['product'])
    <article data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($product->primary_image_id)
            <img src="{{ route('commerce.storefront.image', [$shop->public_id, $product->id]) }}" alt="{{ $page->title_en }}" class="max-h-80 w-full rounded-(--radius-card) object-contain">
        @endif
        {{-- ⭐ গ্যাপ ১১ — বাড়তি ছবি: চাপলে পুরো ছবি নতুন পাতায় (জাভাস্ক্রিপ্ট ছাড়া) --}}
        @if ($photos !== [])
            <ul class="flex flex-wrap gap-2" aria-label="{{ __('commerce::listing_photos.gallery') }}">
                @foreach ($photos as $photoId)
                    <li>
                        <a href="{{ route('commerce.storefront.photo', [$shop->public_id, $product->id, $photoId]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('commerce.storefront.photo', [$shop->public_id, $product->id, $photoId]) }}" alt="{{ $page->title_en }} · {{ $loop->iteration }}"
                                 loading="lazy" class="size-20 rounded-(--radius-field) border border-(--color-border) object-cover">
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <h1 data-page-title class="text-xl font-semibold">{{ app()->getLocale() === 'bn' && filled($page->title_bn) ? $page->title_bn : $page->title_en }}</h1>
        @if ($summary)
            <a href="{{ route('commerce.storefront.reviews', [$shop->public_id, $product->id]) }}" class="text-sm underline">{{ __('commerce::review.line', ['avg' => number_format($summary['avg'], 1), 'n' => $summary['count']]) }}</a>
        @endif
        <p class="text-lg tabular-nums">
            {{ $shop->currency }} {{ \App\Core\Support\Money::format($line['price'], 2) }} @if ($shop->showsVatInside()) <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_tag') }}</span>@endif
            @if ($line['state']->value === 'low')
                · <span class="text-sm text-(--color-badge-warning-ink)">{{ __('commerce::checkout.low') }}</span>
            @elseif ($line['state']->isAdvance())
                {{-- ⭐ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডার --}}
                · <span class="text-sm text-(--color-badge-info-ink)" data-advance="{{ $line['state']->value }}">{{ __('commerce::advance.badge.'.$line['state']->value) }}@if ($line['available_on'] ?? null) · {{ __('commerce::advance.from', ['day' => \Carbon\CarbonImmutable::parse($line['available_on'])->translatedFormat('d M Y')]) }}@endif</span>
            @elseif ($line['state']->value === 'sold_out')
                · <span class="text-sm text-(--color-badge-danger-ink)">{{ __('commerce::checkout.sold_out') }}</span>
                {{-- ⭐ মাল এলে জানান — পছন্দের তালিকায় রাখলে তাকে ফেরার দিন একবার SMS --}}
                @if ($buyer)
                    · <button type="submit" form="wish-page" class="text-xs underline">{{ __('commerce::wishlist.notify_me') }}</button>
                @else
                    · <a href="{{ route('commerce.account.login', $shop->public_id) }}" class="text-xs underline">{{ __('commerce::wishlist.notify_login') }}</a>
                @endif
            @endif
        </p>
        {{-- ⭐ গ্যাপ ৭ — একই মডেলের রূপগুলো (রঙ/মাপ): প্রতিটা নিজের দাম আর অবস্থায়, নিজের পাতায় --}}
        @if (count($options) > 1 || ($options !== [] && (int) $options[0]['product']->id !== (int) $product->id))
            <nav aria-labelledby="options-title" class="text-sm">
                <h2 id="options-title" class="mb-1 font-semibold">{{ __('commerce::checkout.options') }}</h2>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($options as $o)
                        @php($oName = filled($o['product']->variant_label) ? $o['product']->variant_label : (app()->getLocale() === 'bn' && filled($o['product']->name_bn) ? $o['product']->name_bn : $o['product']->name_en))
                        @php($oNote = $shop->currency.' '.\App\Core\Support\Money::format($o['price'], 2).($o['state']->value === 'sold_out' ? ' · '.__('commerce::checkout.sold_out') : ''))
                        @php($oPic = $o['product']->primary_image_id ? route('commerce.storefront.image', [$shop->public_id, $o['product']->id]) : (isset($optionPhotos[$o['product']->id]) ? route('commerce.storefront.photo', [$shop->public_id, $o['product']->id, $optionPhotos[$o['product']->id]]) : null))
                        <li>
                            @if ((int) $o['product']->id === (int) $product->id)
                                <span aria-current="true" class="inline-flex items-center gap-1 rounded-(--radius-field) border-2 border-(--color-border) px-2 py-1 font-semibold">@if ($oPic)<img src="{{ $oPic }}" alt="" loading="lazy" data-option-pic class="size-8 rounded-(--radius-field) object-cover">@endif{{ $oName }} <span class="text-xs tabular-nums">{{ $oNote }}</span></span>
                            @else
                                <a href="{{ isset($optionSlugs[$o['product']->id]) ? route('commerce.storefront.product', [$shop->public_id, $optionSlugs[$o['product']->id]]) : route('commerce.storefront.show', $shop->public_id).'#p-'.$o['product']->id }}"
                                   class="inline-flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1">@if ($oPic)<img src="{{ $oPic }}" alt="" loading="lazy" data-option-pic class="size-8 rounded-(--radius-field) object-cover">@endif{{ $oName }} <span class="text-xs tabular-nums text-(--color-ink-muted)">{{ $oNote }}</span></a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
        {{-- ⓘ ভ্যাট চালু: দোকান ভ্যাটসহ দেখালে তা-ই বলা; পাইকারি দোকান ভ্যাট ছাড়া দেখালে "বিলে ভ্যাট যোগ হবে" --}}
        @if ($shop->showsVatInside())
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_inside') }}</p>
        @elseif ((bool) app(\App\Core\Services\SettingsService::class)->get('sales.vat_enabled', false))
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_added') }}</p>
        @endif
        {{-- ⭐ E9 --}}
        @php($limit = \App\Modules\Commerce\Services\OrderLimits::of($shop)[$product->id] ?? null)
        @include('commerce::storefront.partials.order-limit')
        {{-- ⭐ গ্যাপ ৪৮ --}}
        @include('commerce::storefront.partials.delivery-check', ['check' => $deliveryCheck ?? null, 'areas' => $deliveryAreas ?? []])
        @php($body = app()->getLocale() === 'bn' && filled($page->description_bn) ? $page->description_bn : $page->description_en)
        @if (filled($body))
            <div class="whitespace-pre-line text-sm">{{ $body }}</div>
        @endif
        {{-- ⭐ গ্যাপ ২৭ — ভিডিও কেবল কুকি-ছাড়া ঠিকানায় --}}
        @php($videoSrc = \App\Modules\Commerce\Support\ProductVideo::embed($page->video_url))
        @if ($videoSrc !== null)
            <div class="aspect-video w-full overflow-hidden rounded-(--radius-card)" data-product-video>
                <iframe src="{{ $videoSrc }}" title="{{ __('commerce::listing.video_title', ['name' => $page->title_en]) }}" class="size-full" loading="lazy"
                        referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-presentation"
                        allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
            </div>
        @endif
        @if ($line['state']->value !== 'sold_out')
            <p><x-ui.button tone="primary" :href="route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id">{{ __('commerce::checkout.page_buy') }}</x-ui.button></p>
        @endif
        {{-- ⭐ গ্যাপ ৯ — তুলনায় যোগ/বাদ, আর তালিকা দেখা --}}
        @php($isCompared = in_array((int) $product->id, $compared ?? [], true))
        <form method="POST" action="{{ route('commerce.storefront.compare.toggle', [$shop->public_id, $product->id]) }}" class="flex flex-wrap items-center gap-3 text-sm">
            @csrf
            <button type="submit" aria-pressed="{{ $isCompared ? 'true' : 'false' }}" class="underline">{{ __($isCompared ? 'commerce::checkout.compare.remove' : 'commerce::checkout.compare.add') }}</button>
            @if (($compared ?? []) !== [])
                <a href="{{ route('commerce.storefront.compare', $shop->public_id) }}" class="underline">{{ __('commerce::checkout.compare.see', ['n' => count($compared)]) }}</a>
            @endif
            @error('compare')<span role="alert" class="text-(--color-badge-danger-ink)">{{ $message }}</span>@enderror
        </form>
        <p><a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="text-sm underline">{{ __('commerce::review.back') }}</a></p>
    </article>

    {{-- ⭐ গ্যাপ ৩৯ — কর্মীর বাছা "এগুলোও দেখুন" --}}
    @if (($picked ?? []) !== [])
        <section data-boxed data-related aria-labelledby="related-title" class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="related-title" class="mb-2 text-lg font-semibold">{{ __('commerce::related.title') }}</h2>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($picked as $t)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm">
                        @php($tName = app()->getLocale() === 'bn' && filled($t['product']->name_bn) ? $t['product']->name_bn : $t['product']->name_en)
                        <span class="min-w-0 truncate">
                            @if (isset($togetherSlugs[$t['product']->id]))
                                <a href="{{ route('commerce.storefront.product', [$shop->public_id, $togetherSlugs[$t['product']->id]]) }}" class="underline">{{ $tName }}</a>
                            @else
                                {{ $tName }}
                            @endif
                        </span>
                        <span class="shrink-0 tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format($t['price'], 2) }}</span>
                        <a href="{{ route('commerce.storefront.show', $shop->public_id).'#p-'.$t['product']->id }}" class="shrink-0 underline">{{ __('commerce::checkout.page_buy') }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ⭐ একসাথে কেনা হয় (এই দোকানের অর্ডার থেকে; অন্তত দুই অর্ডারে একসাথে এলে তবেই) --}}
    @if ($together !== [])
        <section data-boxed aria-labelledby="together-title" class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="together-title" class="mb-2 text-lg font-semibold">{{ __('commerce::checkout.together') }}</h2>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($together as $t)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm">
                        @php($tName = app()->getLocale() === 'bn' && filled($t['product']->name_bn) ? $t['product']->name_bn : $t['product']->name_en)
                        <span class="min-w-0 truncate">
                            @if (isset($togetherSlugs[$t['product']->id]))
                                <a href="{{ route('commerce.storefront.product', [$shop->public_id, $togetherSlugs[$t['product']->id]]) }}" class="underline">{{ $tName }}</a>
                            @else
                                {{ $tName }}
                            @endif
                        </span>
                        <span class="shrink-0 tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format($t['price'], 2) }}</span>
                        <a href="{{ route('commerce.storefront.show', $shop->public_id).'#p-'.$t['product']->id }}" class="shrink-0 underline">{{ __('commerce::checkout.page_buy') }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ⭐ সাম্প্রতিক দেখা (এই ক্রেতার সেশন থেকে) --}}
    @if ($viewed !== [])
        <nav aria-labelledby="viewed-title" class="mt-4 text-sm">
            <h2 id="viewed-title" class="mb-1 font-semibold">{{ __('commerce::checkout.viewed') }}</h2>
            <p class="flex flex-wrap gap-x-4 gap-y-1">
                @foreach ($viewed as $v)
                    @php($vName = app()->getLocale() === 'bn' && filled($v['product']->name_bn) ? $v['product']->name_bn : $v['product']->name_en)
                    @if (isset($togetherSlugs[$v['product']->id]))
                        <a href="{{ route('commerce.storefront.product', [$shop->public_id, $togetherSlugs[$v['product']->id]]) }}" class="underline">{{ $vName }}</a>
                    @else
                        <a href="{{ route('commerce.storefront.show', $shop->public_id).'#p-'.$v['product']->id }}" class="underline">{{ $vName }}</a>
                    @endif
                @endforeach
            </p>
        </nav>
    @endif

    @if ($buyer && $line['state']->value === 'sold_out')
        <form id="wish-page" method="POST" action="{{ route('commerce.account.wish', [$shop->public_id, $line['product']->id]) }}" class="hidden">@csrf</form>
    @endif

    {{-- ⭐ E8 — প্রশ্ন ও উত্তর: উত্তর পাওয়া প্রশ্ন সবার; নিজের অপেক্ষার প্রশ্ন কেবল নিজের; প্রশ্ন করতে লগইন --}}
    <section data-boxed aria-labelledby="qa-title" class="mt-4 space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 id="qa-title" class="text-lg font-semibold">{{ __('commerce::question.title') }}</h2>
        @if (session('saved'))
            <p role="status" class="text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</p>
        @endif
        @forelse ($questions as $q)
            <div class="border-t border-(--color-border) pt-2 text-sm">
                <p class="font-medium">{{ $q->body }}</p>
                <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::question.asked_by', ['name' => $q->shownName()]) }} · {{ $q->created_at?->format('d M Y') }}</p>
                <p class="mt-1 whitespace-pre-line">{{ __('commerce::question.answer') }}: {{ $q->answer }}</p>
            </div>
        @empty
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::question.none_shown') }}</p>
        @endforelse
        @foreach ($waiting as $q)
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::question.waiting') }}: {{ $q->body }}</p>
        @endforeach
        @if ($buyer)
            <form method="POST" action="{{ route('commerce.account.ask', [$shop->public_id, $line['product']->id]) }}" class="space-y-2">
                @csrf
                <label for="qa-body" class="block text-sm font-medium">{{ __('commerce::question.ask') }}</label>
                <textarea id="qa-body" name="question" rows="3" maxlength="500" required aria-describedby="qa-hint"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('question') }}</textarea>
                <p id="qa-hint" class="text-xs text-(--color-ink-muted)">{{ __('commerce::question.ask_hint') }}</p>
                @error('question')
                    <p class="text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>
                @enderror
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::question.send') }}</x-ui.button>
            </form>
        @else
            <p><a href="{{ route('commerce.account.login', $shop->public_id) }}" class="text-sm underline">{{ __('commerce::question.login') }}</a></p>
        @endif
    </section>
@endsection
