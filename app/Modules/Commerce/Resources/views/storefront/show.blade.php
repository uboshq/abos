{{-- ⓘ এক পাতার চেকআউট: পণ্য আর পরিমাণ, তারপর ক্রেতার তথ্য, একটা বোতাম ([[StorefrontController::checkout()]]) --}}
@extends('commerce::storefront.layout')

@section('page')
    {{-- ⭐ গ্যাপ ৭৪ — দোকানের ব্যানার --}}
    @if ($shop->theme_banner_id)
        <img src="{{ route('commerce.storefront.brand', [$shop->public_id, 'banner']) }}" alt="{{ $shop->name() }}" data-shop-banner
            class="mb-4 aspect-[3/1] w-full rounded-(--radius-card) object-cover">
    @endif
    {{-- ⭐ সাম্প্রতিক দেখা (এই ক্রেতার সেশন থেকে; কেবল এখন তাকে থাকা) --}}
    @php($recent = collect($viewedIds ?? [])->map(fn ($id) => collect($lines)->first(fn ($l) => (int) $l['product']->id === (int) $id))->filter()->take(4))
    @if ($recent->isNotEmpty())
        <nav aria-label="{{ __('commerce::checkout.viewed') }}" class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            <span class="font-semibold">{{ __('commerce::checkout.viewed') }}:</span>
            @foreach ($recent as $r)
                <a href="{{ isset($pages[$r['product']->id]) ? route('commerce.storefront.product', [$shop->public_id, $pages[$r['product']->id]]) : '#p-'.$r['product']->id }}" class="underline">{{ app()->getLocale() === 'bn' && filled($r['product']->name_bn) ? $r['product']->name_bn : $r['product']->name_en }}</a>
            @endforeach
        </nav>
    @endif
    {{-- ⭐ গ্যাপ ৯ — তুলনার তালিকা (ক্রেতার সেশনে) --}}
    @if (($compared ?? []) !== [])
        <p class="mb-3 text-sm"><a href="{{ route('commerce.storefront.compare', $shop->public_id) }}" class="font-semibold underline">{{ __('commerce::checkout.compare.see', ['n' => count($compared)]) }}</a></p>
    @endif
    @error('compare')<p role="alert" class="mb-3 text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
    {{-- ⭐ D6 কনসেন্ট — দোকান চাইলে: বিজ্ঞাপনের মাপে আগে জিজ্ঞেস (দুটো সমান বোতাম, "না"-ও সমান সহজ) --}}
    @if ($adsAsk ?? false)
        <form method="POST" action="{{ route('commerce.storefront.ads_consent', $shop->public_id) }}" aria-labelledby="ads-q"
              class="mb-4 flex flex-wrap items-center gap-3 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">
            @csrf
            <p id="ads-q" class="flex-1">{{ __('commerce::checkout.ads_question') }}</p>
            <x-ui.button type="submit" name="answer" value="yes" tone="secondary">{{ __('commerce::checkout.ads_yes') }}</x-ui.button>
            <x-ui.button type="submit" name="answer" value="no" tone="secondary">{{ __('commerce::checkout.ads_no') }}</x-ui.button>
        </form>
    @endif
    {{-- ⭐ D6 মাল্টি-কারেন্সি — মুদ্রা বাছা (লিংক, JS নয়); বিল টাকায় --}}
    @if (($curOptions ?? collect())->isNotEmpty())
        <nav aria-label="{{ __('commerce::checkout.currency_label') }}" class="mb-4 flex flex-wrap items-center gap-3 text-sm">
            <span class="text-(--color-ink-muted)">{{ __('commerce::checkout.currency_label') }}:</span>
            <a href="{{ route('commerce.storefront.show', [$shop->public_id, 'cur' => $shop->currency]) }}" @if (! ($cur ?? null)) aria-current="true" class="font-semibold" @else class="underline" @endif>{{ $shop->currency }}</a>
            @foreach ($curOptions as $option)
                <a href="{{ route('commerce.storefront.show', [$shop->public_id, 'cur' => $option->code]) }}" @if (($cur ?? null)?->code === $option->code) aria-current="true" class="font-semibold" @else class="underline" @endif>{{ $option->code }}</a>
            @endforeach
            @if ($cur ?? null)
                <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.currency_note', ['cur' => $cur->code, 'base' => $shop->currency]) }}</span>
            @endif
        </nav>
    @endif
    {{-- ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ: বার্তা আর কবে খুলবে; চেকআউট ফেরে --}}
    @if ($pause ?? null)
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-(--color-badge-warning-ink)">
            <p class="font-medium">{{ $pause->message() }}</p>
            @if ($pause->ends_at)
                <p class="text-sm">{{ __('commerce::shop_pause.back_on', ['when' => $pause->ends_at->format('d M Y, H:i')]) }}</p>
            @endif
        </div>
    @endif
    @error('pause')
        <p role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-(--color-badge-danger-ink)">{{ $message }}</p>
    @enderror
    {{-- ⭐ D6 A/B — উপরের বার্তা (পরীক্ষার রূপ) --}}
    @if ($abBanner ?? null)
        <p class="mb-4 rounded-(--radius-field) bg-(--color-badge-info-bg) px-3 py-2 text-(--color-badge-info-ink)">{{ $abBanner }}</p>
    @endif
    @if (session('saved'))
        <p role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)">{{ session('saved') }}</p>
    @endif
    {{-- ⭐ D5জ — মনে করানোর লিংকে এলে: থামানোর বোতাম (POST) --}}
    @if ($remindCart ?? null)
        <form method="POST" action="{{ route('commerce.cart.stop', [$shop->public_id, request()->query('cart')]) }}" class="mb-4 flex flex-wrap items-center gap-2 text-sm">
            @csrf
            <span>{{ __('commerce::cart.back') }}</span>
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::cart.stop') }}</x-ui.button>
        </form>
    @endif
    {{-- ⭐ গ্যাপ ৮ — খোঁজা, ছাঁকা আর সাজানো (ঠিকানায় থাকে, তাই লিংক শেয়ার করা যায়); অর্ডারের ফর্মের বাইরে --}}
    @if (($shelfCount ?? 0) > 0)
        <form method="GET" action="{{ route('commerce.storefront.show', $shop->public_id) }}" role="search" aria-label="{{ __('commerce::checkout.find.label') }}"
              class="mb-4 flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <x-ui.field name="q" type="search" :label="__('commerce::checkout.find.q')" :value="$find['q']" maxlength="80" />
            @if ($brands !== [])
                <x-ui.select name="brand" :label="__('commerce::checkout.find.brand')" :options="['' => __('commerce::checkout.find.any')] + array_combine($brands, $brands)" :selected="$find['brand'] ?? ''" />
            @endif
            @if (($categories ?? []) !== [])
                <x-ui.select name="category" :label="__('commerce::checkout.find.category')" :options="['' => __('commerce::checkout.find.any')] + $categories" :selected="$find['category'] ?? ''" />
            @endif
            <x-ui.field name="min" type="number" step="0.01" min="0" :label="__('commerce::checkout.find.min')" :value="$find['min']" />
            <x-ui.field name="max" type="number" step="0.01" min="0" :label="__('commerce::checkout.find.max')" :value="$find['max']" />
            <x-ui.select name="sort" :label="__('commerce::checkout.find.sort')" :selected="$find['sort'] ?? 'picks'"
                         :options="collect(\App\Modules\Commerce\Http\Controllers\StorefrontController::SORTS)->mapWithKeys(fn ($k) => [$k => __('commerce::checkout.find.sorts.'.$k)])->all()" />
            <label class="flex items-center gap-2">
                <input type="checkbox" name="in_stock" value="1" class="size-4" @checked($find['in_stock'])>
                {{ __('commerce::checkout.find.in_stock') }}
            </label>
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::checkout.find.go') }}</x-ui.button>
            {{-- Gap 79 --}}
            <a href="{{ route('commerce.storefront.browse', $shop->public_id) }}" class="underline" data-browse-link>{{ __('commerce::browse.open') }}</a>
            @if ($find['q'] !== null || $find['brand'] !== null || $find['category'] !== null || $find['min'] !== null || $find['max'] !== null || $find['in_stock'] || $find['sort'] !== null)
                <a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="underline">{{ __('commerce::checkout.find.clear') }}</a>
                <p role="status" class="w-full text-(--color-ink-muted)">{{ __('commerce::checkout.find.count', ['n' => count($lines), 'of' => $shelfCount]) }}</p>
            @endif
        </form>
    @endif

    <form method="POST" action="{{ route('commerce.storefront.checkout', $shop->public_id) }}" class="space-y-4">
        {{-- ⓘ ভ্যাট চালু: দোকান ভ্যাটসহ দেখালে তা-ই বলা; পাইকারি দোকান ভ্যাট ছাড়া দেখালে "বিলে ভ্যাট যোগ হবে" --}}
        @if ($shop->showsVatInside())
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_inside') }}</p>
        @elseif ((bool) app(\App\Core\Services\SettingsService::class)->get('sales.vat_enabled', false))
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_added') }}</p>
        @endif
        @csrf
        {{-- ⓘ যন্ত্রের ফাঁদ — মানুষ দেখেন না, পর্দা-পাঠকও না --}}
        <div class="hidden" aria-hidden="true">
            <label>Website <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
        </div>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::checkout.products') }}</h2>
            {{-- ⭐ D5গ — প্রাতিষ্ঠানিক ক্রেতা: পাইকারি দাম আর সর্বনিম্ন অর্ডার --}}
            @if ($trade)
                <p class="mb-3 rounded-(--radius-field) bg-(--color-badge-info-bg) px-3 py-2 text-sm text-(--color-badge-info-ink)">
                    {{ __('commerce::checkout.trade_badge') }}@if (bccomp(\App\Core\Support\Money::of($shop->trade_min_order), '0', 4) === 1) · {{ __('commerce::checkout.trade_min', ['min' => $shop->currency.' '.\App\Core\Support\Money::format($shop->trade_min_order, 2)]) }}@endif
                </p>
            @endif
            {{-- ⭐ গ্যাপ ৪১ — ক্যাশ অন ডেলিভারির সর্বোচ্চ --}}
            @if (bccomp(\App\Core\Support\Money::of($shop->cod_max), '0', 4) === 1)
                <p class="mb-3 text-sm text-(--color-ink-muted)" data-cod-max>{{ __('commerce::checkout.cod_max', ['max' => $shop->currency.' '.\App\Core\Support\Money::format($shop->cod_max, 2)]) }}</p>
            @endif
            {{-- ⭐ গ্যাপ ৩৪ — সাধারণ ক্রেতার সর্বনিম্ন অর্ডার --}}
            @if (! $trade && bccomp(\App\Core\Support\Money::of($shop->min_order), '0', 4) === 1)
                <p class="mb-3 text-sm text-(--color-ink-muted)" data-min-order>{{ __('commerce::checkout.min_order', ['min' => $shop->currency.' '.\App\Core\Support\Money::format($shop->min_order, 2)]) }}</p>
            @endif
            @if ($lines === [])
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::checkout.empty') }}</p>
            @else
                {{-- ⭐ D5ঝ — সুপারিশের পণ্য আগে (নিজের অর্ডার থেকে; [[Recommendations]]) --}}
                @php($picks = $picks ?? [])
                @php($wished = $wished ?? [])
                {{-- ⭐ D6 A/B — পরীক্ষার রূপে ক্রম; না থাকলে আগের মতো সুপারিশ আগে --}}
                @php($lines = match ($abSort ?? 'picks') {
                    'price_low' => collect($lines)->sort(fn ($a, $b) => bccomp(\App\Core\Support\Money::of($a['price']), \App\Core\Support\Money::of($b['price']), 4))->values()->all(),
                    'price_high' => $lines,
                    'name' => collect($lines)->sortBy(fn ($l) => mb_strtolower((string) $l['product']->name_en))->values()->all(),
                    'newest' => collect($lines)->sortByDesc(fn ($l) => (int) $l['product']->id)->values()->all(),
                    default => collect($lines)->sortBy(fn ($l) => isset($picks[$l['product']->id]) ? 0 : 1)->values()->all(),
                })
                <ul class="divide-y divide-(--color-border)">
                    @foreach ($lines as $line)
                        @php($product = $line['product'])
                        @php($buyable = $line['state']->value !== 'sold_out')
                        <li id="p-{{ $product->id }}" class="flex items-center justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <p class="truncate font-medium">@if (isset($pages[$product->id]))<a href="{{ route('commerce.storefront.product', [$shop->public_id, $pages[$product->id]]) }}" class="hover:underline">{{ app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en }}</a> @else {{ app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en }} @endif @if (isset($picks[$product->id])) <span class="ms-1 rounded-(--radius-field) bg-(--color-badge-info-bg) px-1.5 text-xs font-normal text-(--color-badge-info-ink)">{{ __('commerce::wishlist.pick.'.$picks[$product->id]) }}</span>@endif</p>
                                {{-- ⭐ D6ক — প্রকাশিত রিভিউয়ের গড়; চাপলে সব রিভিউ --}}
                                @if (isset($ratings[$product->id]))
                                    <a href="{{ route('commerce.storefront.reviews', [$shop->public_id, $product->id]) }}" class="text-xs underline">{{ __('commerce::review.line', ['avg' => number_format($ratings[$product->id]['avg'], 1), 'n' => $ratings[$product->id]['count']]) }}</a>
                                @endif
                                <p class="text-sm tabular-nums text-(--color-ink-muted)">
                                    {{ $shop->currency }} {{ \App\Core\Support\Money::format($line['price'], 2) }} @if ($shop->showsVatInside()) <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_tag') }}</span>@endif
                                    {{-- ⭐ D6 — ক্রেতার বাছা মুদ্রায় আন্দাজ --}}
                                    @if ($cur ?? null)
                                        <span class="text-xs">(≈ {{ $cur->code }} {{ app(\App\Modules\Commerce\Services\ShopCurrencies::class)->show((string) $line['price'], $cur) }})</span>
                                    @endif
                                    {{-- ⭐ D5চ — ফ্ল্যাশ সেল: কখন শেষ, কতটা বাকি (দাম সার্ভারের তাকে) --}}
                                    @if ($line['flash'] ?? null)
                                        · <span class="font-medium text-(--color-badge-danger-ink)">{{ __('commerce::flash.badge', ['until' => $line['flash']->sale?->ends_at?->format('d M H:i')]) }}@if ($line['flash']->left() !== null) · {{ __('commerce::flash.left', ['n' => \App\Core\Support\Money::quantity($line['flash']->left(), 4)]) }}@endif</span>
                                    @endif
                                    @if ($line['state']->value === 'low')
                                        · <span class="text-(--color-badge-warning-ink)">{{ __('commerce::checkout.low') }}</span>
                                    @elseif ($line['state']->isAdvance())
                                        {{-- ⭐ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডার --}}
                                        · <span class="text-(--color-badge-info-ink)" data-advance="{{ $line['state']->value }}">{{ __('commerce::advance.badge.'.$line['state']->value) }}@if ($line['available_on'] ?? null) · {{ __('commerce::advance.from', ['day' => \Carbon\CarbonImmutable::parse($line['available_on'])->translatedFormat('d M Y')]) }}@endif</span>
                                    @elseif (! $buyable)
                                        · <span class="text-(--color-badge-danger-ink)">{{ __('commerce::checkout.sold_out') }}</span>
                                        {{-- ⭐ মাল এলে জানান — পছন্দের তালিকার পুরনো পথ (তাকে ফিরলে একবার SMS, [[Wishlists::runBackInStock()]]) --}}
                                        @if (! $buyer)
                                            · <a href="{{ route('commerce.account.login', $shop->public_id) }}" class="text-xs underline">{{ __('commerce::wishlist.notify_login') }}</a>
                                        @elseif (! in_array($product->id, $wished, true))
                                            · <button type="submit" form="wish-{{ $product->id }}" class="text-xs underline">{{ __('commerce::wishlist.notify_me') }}</button>
                                        @else
                                            · <span class="text-xs">{{ __('commerce::wishlist.notify_on') }}</span>
                                        @endif
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                            {{-- ⭐ গ্যাপ ৯ — তুলনায় যোগ/বাদ; বোতাম চেকআউটের বাইরের নিজের ফর্মের (form=…) --}}
                            @php($isCompared = in_array((int) $product->id, $compared ?? [], true))
                            <button type="submit" form="compare-{{ $product->id }}" aria-pressed="{{ $isCompared ? 'true' : 'false' }}"
                                    class="text-xs underline">{{ __($isCompared ? 'commerce::checkout.compare.remove' : 'commerce::checkout.compare.add') }}</button>
                            {{-- ⭐ D5ঝ — পছন্দের তালিকা: লগইন করা ক্রেতা; বোতাম চেকআউটের বাইরের নিজের ফর্মের (form=…) — Enter চাপলে অর্ডারই যায় --}}
                            @if ($buyer)
                                @php($isWished = in_array($product->id, $wished, true))
                                <button type="submit" form="wish-{{ $product->id }}"
                                        aria-pressed="{{ $isWished ? 'true' : 'false' }}" aria-label="{{ __($isWished ? 'commerce::wishlist.remove' : 'commerce::wishlist.add') }}"
                                        title="{{ __($isWished ? 'commerce::wishlist.remove' : 'commerce::wishlist.add') }}"
                                        class="rounded-(--radius-field) px-1 text-lg leading-none {{ $isWished ? 'text-(--color-badge-danger-ink)' : 'text-(--color-ink-muted)' }}">{{ $isWished ? '♥' : '♡' }}</button>
                            @endif
                            @if ($buyable)
                                <label class="flex items-center gap-2 text-sm">
                                    <span class="text-(--color-ink-muted)">{{ __('commerce::checkout.qty') }}</span>
                                    {{-- ⭐ E9 — সীমা থাকলে সর্বোচ্চ আর ছোট লেখা; ০ মানে এই পণ্য নিচ্ছেন না, তাই min ০-ই থাকে ([[OrderLimits]]) --}}
                                    @php($limit = \App\Modules\Commerce\Services\OrderLimits::of($shop)[$product->id] ?? null)
                                    <input type="number" name="qty[{{ $product->id }}]" value="{{ old('qty.'.$product->id, $prefill[$product->id] ?? null) }}" min="0" max="{{ $limit['max'] ?? 1000 }}" step="1" inputmode="numeric"
                                           @if ($limit) aria-describedby="limit-{{ $product->id }}" @endif
                                           class="w-20 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-end tabular-nums">
                                </label>
                                @include('commerce::storefront.partials.order-limit')
                            @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.price_note') }}</p>
            @endif
        </section>

        {{-- ⭐ E3 — কিট: এক ক্লিকে কয়েকটা পণ্য; দাম উপাদানের যোগফল, কেনার সময় উপাদানের লাইন হয়ে বসে --}}
        @if (($kits ?? []) !== [])
            <section data-boxed aria-labelledby="kits-h" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="kits-h" class="mb-3 text-sm font-semibold">{{ __('commerce::bundle.title') }}</h2>
                <ul class="divide-y divide-(--color-border)">
                    @foreach ($kits as $kit)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $kit['bundle']->name() }}</p>
                                <p class="text-xs text-(--color-ink-muted)">{{ $kit['bundle']->items->map(fn ($i) => (app()->getLocale() === 'bn' && filled($i->product?->name_bn) ? $i->product->name_bn : $i->product?->name_en).' × '.rtrim(rtrim(\App\Core\Support\Money::round($i->qty, 4), '0'), '.'))->implode(' + ') }}</p>
                                <p class="text-sm tabular-nums text-(--color-ink-muted)">{{ $shop->currency }} {{ \App\Core\Support\Money::format($kit['price'], 2) }}
                                    @unless ($kit['buyable']) · <span class="text-(--color-badge-danger-ink)">{{ __('commerce::checkout.sold_out') }}</span>@endunless</p>
                            </div>
                            @if ($kit['buyable'])
                                <label class="flex items-center gap-2 text-sm">
                                    <span class="text-(--color-ink-muted)">{{ __('commerce::checkout.qty') }}</span>
                                    <input type="number" name="kit[{{ $kit['bundle']->id }}]" value="{{ old('kit.'.$kit['bundle']->id) }}" min="0" max="{{ $kit['max'] }}" step="1" inputmode="numeric"
                                           title="{{ __('commerce::bundle.max_hint', ['n' => $kit['max']]) }}"
                                           class="w-20 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-end tabular-nums">
                                </label>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('commerce::bundle.note') }}</p>
            </section>
        @endif

        @if ($lines !== [])
            <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="text-sm font-semibold">{{ __('commerce::checkout.your_details') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field name="name" :label="__('commerce::checkout.name')" :value="$savedAddress?->name ?? $buyer?->name()" required maxlength="120" autocomplete="name" />
                    <x-ui.field name="phone" type="tel" :label="__('commerce::checkout.phone')" :value="$savedAddress?->phone ?? $buyer?->phone" required maxlength="20" autocomplete="tel" inputmode="tel" />
                    {{-- ⭐ গ্যাপ ৬১ — বড় COD-তে ফোনের কোড: দোকানে চালু আর লগইন না থাকলে; কোড যায় প্রথমবার অর্ডার দিলে --}}
                    @if ($buyer === null && ((float) $shop->cod_otp_over > 0 || $shop->phone_code_required))
                        <x-ui.field name="phone_code" inputmode="numeric" maxlength="10" autocomplete="one-time-code" data-cod-code
                                    :label="__('commerce::cod_check.code')" :hint="$shop->phone_code_required ? __('commerce::cod_check.code_hint_all') : __('commerce::cod_check.code_hint', ['over' => $shop->currency.' '.\App\Core\Support\Money::format($shop->cod_otp_over, 2)])" />
                    @endif
                    {{-- ⭐ গ্যাপ ৭০ — কুপন (খাটে অর্ডার বসার সময়; না খাটলে কারণসহ ফেরে) --}}
                    <x-ui.field name="coupon" maxlength="40" autocomplete="off" spellcheck="false" data-coupon-field :label="__('commerce::coupon.field')" :value="old('coupon')" />
                    {{-- ⭐ গ্যাপ ৭১ — পয়েন্ট খরচ: কেবল লগইন করা ক্রেতা, ব্যালান্স থাকলে --}}
                    @if ($buyer !== null && app(\App\Core\Contracts\SalesOffers::class)->enabled())
                        @php($myPoints = app(\App\Core\Contracts\SalesOffers::class)->pointsOf((int) $buyer->id))
                        @if (bccomp((string) $myPoints['points'], '0', 4) > 0)
                            <x-ui.field name="points" type="number" min="0" step="1" inputmode="numeric" data-points-field :label="__('commerce::points.field')" :value="old('points')"
                                        :hint="__('commerce::points.hint', ['points' => \App\Core\Support\Money::format((string) $myPoints['points'], 0), 'worth' => \App\Core\Support\Money::format((string) $myPoints['worth'], 2)])" />
                        @endif
                    @endif
                </div>
                <fieldset class="space-y-1">
                    <legend class="text-sm font-medium">{{ __('commerce::checkout.how') }}</legend>
                    @foreach ($fulfilments as $way)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="radio" name="fulfilment" value="{{ $way }}" class="size-4" @checked(old('fulfilment', 'delivery') === $way)>
                            {{ __('commerce::checkout.fulfilment.'.$way) }}
                        </label>
                    @endforeach
                    {{-- ⭐ E10 — কোথায় তুলবেন --}}
                    @if (in_array('pickup', $fulfilments, true))
                        <a href="{{ route('commerce.storefront.pickups', $shop->public_id) }}" class="text-xs underline">{{ __('commerce::pickup.where') }}</a>
                    @endif
                </fieldset>
                <fieldset class="space-y-1">
                    <legend class="text-sm font-medium">{{ __('commerce::checkout.pay_choose') }}</legend>
                    @foreach ($payModes as $mode)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="radio" name="pay_mode" value="{{ $mode }}" class="size-4" @checked(old('pay_mode', $payModes[0]) === $mode)>
                            {{ __('commerce::checkout.pay_mode.'.$mode) }}
                        </label>
                    @endforeach
                </fieldset>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field name="ship_address" :label="__('commerce::checkout.address')" :value="$savedAddress?->address" maxlength="500" autocomplete="street-address" />
                    <x-ui.field name="ship_area" :label="__('commerce::checkout.area')" :value="$savedAddress?->area" maxlength="120"
                                :hint="$zones->isEmpty() ? null : __('commerce::checkout.zone_hint', ['list' => $zones->map(fn ($z) => $z->areas.': '.\App\Core\Support\Money::format($z->charge, 2).((int) $z->days > 0 ? ' ('.__('commerce::delivery_promise.days', ['n' => $z->days]).')' : ''))->implode(' · ')])" />
                </div>
                {{-- ⭐ ফ্রি ডেলিভারি — সই হওয়া দোকানের নিয়ম থাকলে ([[FreeDelivery]]) --}}
                @php($freeRule = app(\App\Modules\Commerce\Services\FreeDelivery::class)->active($shop))
                @if ($freeRule)
                    <p class="text-sm text-(--color-badge-success-ink)" data-free-delivery>{{ __('commerce::free_delivery.hint', ['amount' => $shop->currency.' '.\App\Core\Support\Money::format((string) $freeRule->min_goods, 2)]) }}</p>
                @endif
                @if ($trade)
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-ui.field name="buyer_ref" :label="__('commerce::checkout.buyer_ref')" maxlength="60" :hint="__('commerce::checkout.buyer_ref_hint')" />
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium">{{ __('commerce::checkout.quick') }}</span>
                            <textarea name="quick" rows="4" maxlength="3000" spellcheck="false" aria-describedby="quick-hint"
                                      class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 font-mono">{{ old('quick') }}</textarea>
                            <span id="quick-hint" class="block text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.quick_hint') }}</span>
                            @error('quick')<span class="block text-xs text-(--color-badge-danger-ink)">{{ $message }}</span>@enderror
                        </label>
                    </div>
                @endif
                {{-- ⭐ D5ঙ — লগইন করা ক্রেতা: এই অর্ডার নিয়মিত --}}
                @if ($buyer)
                    <x-ui.select name="repeat_every" :label="__('commerce::subscription.repeat')" placeholder="—" :selected="old('repeat_every')"
                                 :options="collect(\App\Modules\Commerce\Models\Subscription::EVERY)->mapWithKeys(fn ($d) => [$d => __('commerce::subscription.every', ['days' => $d])])->all()"
                                 :hint="__('commerce::subscription.repeat_hint')" />
                @endif
                {{-- ⭐ E4 — সময়-ঘর (দোকানে চালু থাকলে; ভরা ঘর তালিকায় আসে না) --}}
                @if ((bool) $shop->slots_on)
                    @if (($slots ?? []) === [])
                        <p class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('commerce::checkout.slot_none') }}</p>
                    @else
                        <x-ui.select name="slot" :label="__('commerce::checkout.slot')" :hint="__('commerce::checkout.slot_hint')" required
                                     :selected="old('slot')" :options="collect($slots)->mapWithKeys(fn ($s) => [$s['value'] => $s['label']])->all()" />
                    @endif
                @endif
                {{-- ⭐ ক্রেতার BIN — দোকানে চালু থাকলে, ঐচ্ছিক; আগের BIN আগে থেকে ভরা ([[BuyerBin]]) --}}
                @if ((bool) $shop->ask_bin)
                    <x-ui.field name="buyer_bin" :label="__('commerce::checkout.bin')" maxlength="20" inputmode="numeric" autocomplete="off" data-buyer-bin
                                :value="old('buyer_bin', app(\App\Modules\Commerce\Services\BuyerBin::class)->prefill($shop, $buyer))" :hint="__('commerce::checkout.bin_hint')" />
                @endif
                <x-ui.field name="note" :label="__('commerce::checkout.note')" maxlength="500" />
                @include('commerce::storefront.partials.gift-options')
                {{-- ⭐ D5জ — ক্রেতার নিজের টিক; শুরুতে খালি --}}
                @if ($shop->cart_reminders)
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="remind" value="1" @checked(old('remind')) class="mt-1">
                        <span>{{ __('commerce::cart.remind') }}</span>
                    </label>
                @endif
                {{-- ⭐ D6 কনসেন্ট — অফারের খবর: শুরুতে খালি, টিক দিলে তবেই "হ্যাঁ" (খাতা থাকলে কেবল) --}}
                @if ($offersAsk ?? false)
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="offers_sms" value="1" @checked(old('offers_sms')) class="mt-1">
                        <span>{{ __('commerce::checkout.offers_sms') }}</span>
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="offers_email" value="1" @checked(old('offers_email')) class="mt-1">
                        <span>{{ __('commerce::checkout.offers_email') }}</span>
                    </label>
                @endif
                {{-- ⭐ গ্যাপ ৪০ — দোকানের শর্তে সম্মতি; শুরুতে খালি --}}
                @if ($termsOn ?? false)
                    <label class="flex items-start gap-2 text-sm" data-accept-terms>
                        <input type="checkbox" name="accept_terms" value="1" @checked(old('accept_terms')) class="mt-1">
                        <span>{{ __('commerce::terms.accept_before') }} <a href="{{ route('commerce.storefront.page', [$shop->public_id, $shop->terms_slug]) }}" class="underline" target="_blank" rel="noopener">{{ __('commerce::terms.link') }}</a></span>
                    </label>
                    @error('accept_terms')<p role="alert" class="text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
                @endif
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button type="submit" tone="primary">{{ __('commerce::checkout.place') }}</x-ui.button>
                    {{-- ⭐ E2 — প্রাতিষ্ঠানিক ক্রেতা: একই পরিমাণে দর চাওয়া (অর্ডার নয়) --}}
                    @if ($quoteOpen ?? false)
                        <x-ui.button type="submit" tone="secondary" formaction="{{ route('commerce.storefront.quote', $shop->public_id) }}" formnovalidate
                                     aria-describedby="quote-hint">{{ __('commerce::quote.ask') }}</x-ui.button>
                        <span id="quote-hint" class="text-xs text-(--color-ink-muted)">{{ __('commerce::quote.ask_hint') }}</span>
                    @endif
                </div>
            </section>
        @endif
        @include('commerce::storefront.partials.saved-cart-save') {{-- ⭐ E5 --}}
    </form>
    {{-- ⭐ গ্যাপ ৯ — তুলনার ছোট ফর্মগুলো (চেকআউটের ফর্মের বাইরে) --}}
    @foreach ($lines as $line)
        <form id="compare-{{ $line['product']->id }}" method="POST" action="{{ route('commerce.storefront.compare.toggle', [$shop->public_id, $line['product']->id]) }}" class="hidden">@csrf</form>
    @endforeach
    {{-- ⭐ D5ঝ — পছন্দের তালিকার ছোট ফর্মগুলো (চেকআউটের ফর্মের বাইরে; ভেতরে ফর্ম চলে না) --}}
    @if ($buyer)
        @foreach ($lines as $line)
            <form id="wish-{{ $line['product']->id }}" method="POST" action="{{ route('commerce.account.wish', [$shop->public_id, $line['product']->id]) }}" class="hidden">@csrf</form>
        @endforeach
    @endif
@endsection
