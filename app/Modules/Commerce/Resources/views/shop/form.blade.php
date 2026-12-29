{{--
    ⭐ অনলাইন দোকান — নতুন বা বদল (ডিজিটাল কমার্স D1, নমুনার পর্দা ৩, মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।

    ⓘ উপরে দোকানের ঘর; দোকান তৈরি হলে নিচে ঠিকানা (ডোমেইন), গুদাম, আর চালু/বন্ধ — প্রতিটা আলাদা ফর্ম।
    ⓘ চালুর শর্ত (দামের তালিকা, গুদাম, প্রধান ঠিকানা) সেবায় যাচাই হয়; এখানে কেবল কী বাকি তা দেখানো।
--}}
@php
    $isNew = ! $shop->exists;
    $canManage = auth()->user()?->can('commerce.shop.manage') ?? false;
    $status = $shop->status?->value ?? 'draft';
    $missing = array_filter([
        $shop->price_list_id ? null : __('commerce::shop.refuse.no_price_list'),
        ($isNew || $shop->warehouses->isEmpty()) ? __('commerce::shop.refuse.no_warehouse') : null,
        ($isNew || ! $shop->domains->contains('is_primary', true)) ? __('commerce::shop.refuse.no_domain') : null,
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('commerce::shop.new') : $shop->name() }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('commerce::shop.new') : $shop->code.' · '.$shop->name()" />
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
                {{ session('saved') }}
            </div>
        @endif

        @unless ($isNew)
        {{-- ⭐ নতুন ক্রেতা অর্ডার দিতে পারবেন না — gateway নেই আর শুরুর সীমা 0 ([[NewBuyerReadiness]], CO 20 Dec 2026) --}}
    @if (app(\App\Modules\Commerce\Services\NewBuyerReadiness::class)->newBuyersCannotOrder())
        <p role="status" data-shop-new-buyers-blocked class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('commerce::shop.new_buyers_blocked') }}</p>
    @endif
        @endunless

        <x-ui.errors />

        <form method="POST" action="{{ $isNew ? route('commerce.shop.store') : route('commerce.shop.update', $shop) }}" class="space-y-4">
            @csrf
            @unless ($isNew) @method('PUT') @endunless

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::shop.section.basics') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.field name="code" spellcheck="false" autocomplete="off" :label="__('commerce::shop.field.code')" :value="old('code', $shop->code)" required />
                    <x-ui.field name="name_en" :label="__('commerce::shop.field.name_en')" :value="old('name_en', $shop->name_en)" required />
                    <x-ui.field name="name_bn" :label="__('commerce::shop.field.name_bn')" :value="old('name_bn', $shop->name_bn)" />
                    <x-ui.select name="branch_id" :label="__('commerce::shop.field.branch')" :options="$branches"
                                 :selected="old('branch_id', $shop->branch_id)" placeholder="—" :hint="__('commerce::shop.hint.branch')" />
                    <x-ui.select name="price_list_id" :label="__('commerce::shop.field.price_list')" :options="$priceLists"
                                 :selected="old('price_list_id', $shop->price_list_id)" placeholder="—" :hint="__('commerce::shop.hint.price_list')" />
                    <x-ui.select name="default_locale" :label="__('commerce::shop.field.locale')" :options="['bn' => 'বাংলা', 'en' => 'English']"
                                 :selected="old('default_locale', $shop->default_locale)" required />
                    <x-ui.select name="currency" :label="__('commerce::shop.field.currency')" :options="['BDT' => 'BDT (৳)']"
                                 :selected="old('currency', $shop->currency)" required />
                    <x-ui.field name="low_stock_below" type="number" numeric :label="__('commerce::shop.field.low_stock_below')"
                                :value="old('low_stock_below', $shop->low_stock_below)" :hint="__('commerce::shop.hint.low_stock_below')" />
                </div>

                <div class="mt-3 flex flex-wrap gap-6">
                    @foreach (['show_sold_out', 'phone_code_required', 'pickup_code_required', 'zones_only', 'buyers_only', 'sign_in_google', 'sign_in_microsoft', 'trade_open', 'ads_consent'] as $flag)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="{{ $flag }}" value="0">
                            <input type="checkbox" name="{{ $flag }}" value="1" class="size-4" @checked(old($flag, $shop->{$flag}))>
                            {{ __('commerce::shop.field.'.$flag) }}
                        </label>
                    @endforeach
                </div>

                {{-- ⭐ D6 — দেখানোর মুদ্রা: ক্রেতা দাম আন্দাজে নিজের মুদ্রায় দেখেন; বিল টাকায় --}}
                @if (($currencies ?? []) !== [])
                    <fieldset class="mt-3 space-y-1">
                        <legend class="text-sm font-medium">{{ __('commerce::shop.field.show_currencies') }}</legend>
                        <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::shop.hint.show_currencies') }}</p>
                        <div class="flex flex-wrap gap-4">
                            @foreach ($currencies as $code)
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="show_currencies[]" value="{{ $code }}" class="size-4" @checked(in_array($code, old('show_currencies', $shop->show_currencies ?? []) ?: [], true))>
                                    {{ $code }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                {{-- ⭐ D5গ — B2B: প্রাতিষ্ঠানিক ক্রেতার (দলের ধরন B2B, লগইন করা) পাইকারি দাম আর সর্বনিম্ন অর্ডার --}}
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.select name="trade_price_list_id" :label="__('commerce::shop.field.trade_price_list')" :options="$priceLists"
                                 :selected="old('trade_price_list_id', $shop->trade_price_list_id)" placeholder="—" :hint="__('commerce::shop.hint.trade_price_list')" />
                    <x-ui.field name="trade_min_order" type="number" numeric :label="__('commerce::shop.field.trade_min_order')"
                                :value="old('trade_min_order', $shop->trade_min_order ?? '0')" :hint="__('commerce::shop.hint.trade_min_order')" />
                </div>

                {{-- ⭐ D5ছ — রেফারাল: বন্ধু আনলে স্টোর ক্রেডিট --}}
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="flex items-end gap-2 text-sm">
                        <input type="hidden" name="referral_on" value="0">
                        <input type="checkbox" name="referral_on" value="1" class="size-4" @checked(old('referral_on', $shop->referral_on))>
                        {{ __('commerce::shop.field.referral_on') }}
                    </label>
                    <x-ui.field name="referral_reward" type="number" numeric :label="__('commerce::shop.field.referral_reward')" :value="old('referral_reward', $shop->referral_reward ?? '0')" />
                    <x-ui.field name="referral_percent" type="number" numeric :label="__('commerce::shop.field.referral_percent')" :value="old('referral_percent', $shop->referral_percent ?? '0')" />
                    <x-ui.field name="referral_min_order" type="number" numeric :label="__('commerce::shop.field.referral_min_order')" :value="old('referral_min_order', $shop->referral_min_order ?? '0')"
                                :hint="__('commerce::shop.hint.referral')" />
                </div>

                {{-- ⭐ E4 — পিকআপ আর ডেলিভারির সময়-ঘর --}}
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {{-- ⭐ ক্রেতার BIN চেকআউটে ([[BuyerBin]]) --}}
                    <label class="flex items-end gap-2 text-sm">
                        <input type="hidden" name="ask_bin" value="0">
                        <input type="checkbox" name="ask_bin" value="1" class="size-4" @checked(old('ask_bin', $shop->ask_bin))>
                        {{ __('commerce::shop.field.ask_bin') }}
                    </label>
                    <label class="flex items-end gap-2 text-sm">
                        <input type="hidden" name="slots_on" value="0">
                        <input type="checkbox" name="slots_on" value="1" class="size-4" @checked(old('slots_on', $shop->slots_on))>
                        {{ __('commerce::shop.field.slots_on') }}
                    </label>
                    <x-ui.field name="slot_windows" :label="__('commerce::shop.field.slot_windows')" maxlength="300" spellcheck="false"
                                :value="old('slot_windows', implode(', ', (array) ($shop->slot_windows ?? [])))" :hint="__('commerce::shop.hint.slot_windows')" />
                    <x-ui.field name="slot_days" type="number" :label="__('commerce::shop.field.slot_days')" :value="old('slot_days', $shop->slot_days ?? 3)" min="1" max="14" />
                    <x-ui.field name="slot_capacity" type="number" :label="__('commerce::shop.field.slot_capacity')" :value="old('slot_capacity', $shop->slot_capacity ?? 0)" min="0"
                                :hint="__('commerce::shop.hint.slot_capacity')" />
                    <x-ui.field name="slot_lead_minutes" type="number" :label="__('commerce::shop.field.slot_lead_minutes')" :value="old('slot_lead_minutes', $shop->slot_lead_minutes ?? 120)" min="0" max="2880" />
                </div>

                {{-- ⭐ E6 — ফেলে যাওয়া কার্টের ধাপ; শেষ ধাপের কুপন কেবল অনুমোদিত চালু কুপন থেকে --}}
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <x-ui.field name="cart_steps" :label="__('commerce::shop.field.cart_steps')" maxlength="60" spellcheck="false"
                                :value="old('cart_steps', implode(', ', $shop->cartSteps()))" :hint="__('commerce::shop.hint.cart_steps')" />
                    <x-ui.select name="cart_coupon" :label="__('commerce::shop.field.cart_coupon')" :options="$coupons"
                                 :selected="old('cart_coupon', $shop->cart_coupon)" placeholder="—" :hint="__('commerce::shop.hint.cart_coupon')" />
                </div>
                @include('commerce::shop.partials.gift')

                {{-- ⭐ ভ্যাট চালু থাকলে দাম ভ্যাটসহ দেখানো ডিফল্ট; পাইকারি দোকান চাইলে ভ্যাট ছাড়া --}}
                <label class="mt-3 flex items-center gap-2 text-sm">
                    <input type="hidden" name="prices_ex_vat" value="0">
                    <input type="checkbox" name="prices_ex_vat" value="1" class="size-4" @checked(old('prices_ex_vat', $shop->prices_ex_vat))>
                    {{ __('commerce::shop.field.prices_ex_vat') }}
                </label>

                {{-- ⭐ E10 — পিকআপের পাতা: খোলার সময়, কথা, ম্যাপের স্থানাঙ্ক (ঠিকানা আর ফোন শাখার নিজের ঘর থেকে) --}}
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.field name="pickup_hours" :label="__('commerce::shop.field.pickup_hours')" maxlength="120" :value="old('pickup_hours', $shop->pickup_hours)"
                                :hint="__('commerce::shop.hint.pickup_hours')" />
                    <x-ui.field name="pickup_note" :label="__('commerce::shop.field.pickup_note')" maxlength="300" :value="old('pickup_note', $shop->pickup_note)" />
                    {{-- ⭐ গ্যাপ ৩০ — আগাম টাকা না এলে নিজে বাতিল; খালি = বন্ধ --}}
                    <x-ui.field name="unpaid_cancel_hours" type="number" min="1" :max="\App\Modules\Commerce\Services\UnpaidOrderCancels::MAX_HOURS" step="1"
                                :label="__('commerce::unpaid_cancel.field')" :value="old('unpaid_cancel_hours', $shop->unpaid_cancel_hours)"
                                :hint="__('commerce::unpaid_cancel.hint', ['max' => \App\Modules\Commerce\Services\UnpaidOrderCancels::MAX_HOURS])" />
                    {{-- ⭐ গ্যাপ ৪১ — ক্যাশ অন ডেলিভারির সর্বোচ্চ; 0 = নেই --}}
                    <x-ui.field name="cod_max" type="number" numeric :label="__('commerce::shop.field.cod_max')"
                                :value="old('cod_max', $shop->cod_max ?? '0')" :hint="__('commerce::shop.hint.cod_max')" />
                    {{-- ⭐ গ্যাপ ৬১ — বড় COD-তে ফোনের কোড; 0 = বন্ধ --}}
                    <x-ui.field name="cod_otp_over" type="number" numeric :label="__('commerce::cod_check.field')"
                                :value="old('cod_otp_over', $shop->cod_otp_over ?? '0')" :hint="__('commerce::cod_check.hint')" />
                    {{-- ⭐ গ্যাপ ৪০ — চেকআউটে শর্তে সম্মতি; খালি = চাওয়া হয় না --}}
                    <x-ui.field name="terms_slug" maxlength="120" :label="__('commerce::terms.field')" :value="old('terms_slug', $shop->terms_slug)" :hint="__('commerce::terms.hint')" />
                    {{-- ⭐ গ্যাপ ৩৪ — সাধারণ ক্রেতার সর্বনিম্ন অর্ডার; 0 = নেই --}}
                    <x-ui.field name="min_order" type="number" numeric :label="__('commerce::shop.field.min_order')"
                                :value="old('min_order', $shop->min_order ?? '0')" :hint="__('commerce::shop.hint.min_order')" />
                    {{-- ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে বাতিল; খালি = বন্ধ --}}
                    {{-- ⭐ গ্যাপ ৪৬ — ক্রেতা নিজে ঠিকানা ঠিক করেন ([[BuyerAddressFix]]) --}}
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="buyer_address_edit" value="0">
                        <input type="checkbox" name="buyer_address_edit" value="1" class="size-4" @checked(old('buyer_address_edit', $shop->buyer_address_edit))>
                        {{ __('commerce::address_fix.field') }}
                    </label>
                    {{-- ⭐ রিভিউ (গ্যাপ ৪৭) — দাম কমার SMS বিপণন: দোকানপিছু, ডিফল্ট বন্ধ --}}
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="price_drop_sms" value="0">
                        <input type="checkbox" name="price_drop_sms" value="1" class="size-4" @checked(old('price_drop_sms', $shop->price_drop_sms))>
                        {{ __('commerce::wishlist.price_shop_field') }}
                    </label>
                    {{-- ⭐ গ্যাপ ৬৯ — ক্রেতাকে অর্ডারের SMS; ডিফল্ট বন্ধ --}}
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="order_sms" value="0">
                        <input type="checkbox" name="order_sms" value="1" class="size-4" @checked(old('order_sms', $shop->order_sms))>
                        {{ __('commerce::order_texts.field') }}
                    </label>
                    {{-- Gap 76: left-cart reminders, per shop, default off --}}
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="cart_reminders" value="0">
                        <input type="checkbox" name="cart_reminders" value="1" class="size-4" @checked(old('cart_reminders', $shop->cart_reminders))>
                        {{ __('commerce::cart.shop_field') }}
                    </label>
                    {{-- ⭐ গ্যাপ ৬৭ — ফিডে কেবল মজুদে থাকা পণ্য --}}
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="feed_in_stock_only" value="0">
                        <input type="checkbox" name="feed_in_stock_only" value="1" class="size-4" @checked(old('feed_in_stock_only', $shop->feed_in_stock_only))>
                        {{ __('commerce::shop.feed.in_stock_only') }}
                    </label>
                    <x-ui.field name="buyer_cancel_minutes" type="number" min="1" :max="\App\Modules\Commerce\Services\BuyerCancels::MAX_MINUTES" step="1"
                                :label="__('commerce::buyer_cancel.field')" :value="old('buyer_cancel_minutes', $shop->buyer_cancel_minutes)"
                                :hint="__('commerce::buyer_cancel.hint', ['max' => \App\Modules\Commerce\Services\BuyerCancels::MAX_MINUTES])" />
                    {{-- ⭐ গ্যাপ ৫১ — দিনে সর্বোচ্চ অর্ডার; খালি = সীমা নেই --}}
                    <x-ui.field name="max_orders_per_day" type="number" min="1" :max="\App\Modules\Commerce\Services\OrderLimits::MAX_PER_DAY" step="1"
                                :label="__('commerce::limits.per_day_field')" :value="old('max_orders_per_day', $shop->max_orders_per_day)"
                                :hint="__('commerce::limits.per_day_hint')" />
                    {{-- ⭐ গ্যাপ ২৫ — দোকানের robots.txt; খালি = নিরাপদ ডিফল্ট --}}
                    <label for="ta-robotstxt" class="block text-sm sm:col-span-2" data-robots-txt>
                        <span class="mb-1 block font-medium">{{ __('commerce::shop.robots_txt') }}</span>
                        <textarea id="ta-robotstxt" name="robots_txt" rows="5" maxlength="5000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 font-mono text-xs">{{ old('robots_txt', $shop->robots_txt) }}</textarea>
                        <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('commerce::shop.robots_txt_hint') }}</span>
                        @error('robots_txt')<span class="block text-xs text-(--color-danger)">{{ $message }}</span>@enderror
                    </label>
                    <x-ui.field name="pickup_lat" type="number" step="0.0000001" :label="__('commerce::shop.field.pickup_lat')" :value="old('pickup_lat', $shop->pickup_lat)" />
                    <x-ui.field name="pickup_lng" type="number" step="0.0000001" :label="__('commerce::shop.field.pickup_lng')" :value="old('pickup_lng', $shop->pickup_lng)"
                                :hint="__('commerce::shop.hint.pickup_map')" />
                </div>
            </section>

            @if ($canManage)
                <x-ui.form-actions :cancel="route('commerce.shop.index')" />
            @endif
        </form>

        @unless ($isNew)
            <div class="grid gap-4 lg:grid-cols-2">
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::shop.section.domains') }}</h2>
                    <ul class="mb-3 space-y-1 text-sm">
                        @forelse ($shop->domains as $domain)
                            <li class="flex items-center gap-2">
                                <span class="font-mono">{{ $domain->host }}</span>
                                @if ($domain->is_primary)
                                    <span class="rounded-full bg-(--color-badge-info-bg) px-2 py-0.5 text-xs text-(--color-badge-info-ink)">{{ __('commerce::shop.primary') }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="text-(--color-ink-muted)">{{ __('commerce::shop.no_domains') }}</li>
                        @endforelse
                    </ul>
                    @if ($canManage)
                        <form method="POST" action="{{ route('commerce.shop.domain.store', $shop) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <x-ui.field name="host" spellcheck="false" autocomplete="off" :label="__('commerce::shop.field.domain')" placeholder="shop.example.com" required />
                            <label class="mb-2 flex items-center gap-2 text-sm">
                                <input type="hidden" name="primary" value="0">
                                <input type="checkbox" name="primary" value="1" class="size-4">
                                {{ __('commerce::shop.primary') }}
                            </label>
                            <x-ui.button type="submit" tone="secondary" icon="plus">{{ __('commerce::shop.add_domain') }}</x-ui.button>
                        </form>
                    @endif
                </section>

                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::shop.section.warehouses') }}</h2>
                    <ul class="mb-3 space-y-1 text-sm">
                        @forelse ($shop->warehouses as $link)
                            <li>{{ $warehouseNames[$link->warehouse_id] ?? '—' }}</li>
                        @empty
                            <li class="text-(--color-ink-muted)">{{ __('commerce::shop.no_warehouses') }}</li>
                        @endforelse
                    </ul>
                    @if ($canManage && $warehouses !== [])
                        <form method="POST" action="{{ route('commerce.shop.warehouse.store', $shop) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <x-ui.select name="warehouse_id" :label="__('commerce::shop.field.warehouse')" :options="$warehouses" placeholder="—" required />
                            <x-ui.button type="submit" tone="secondary" icon="plus">{{ __('commerce::shop.add_warehouse') }}</x-ui.button>
                        </form>
                    @endif
                </section>
            </div>

            {{-- ⭐ গ্যাপ ৭৪ — দোকানের চেহারা: রং, লোগো, ব্যানার --}}
            <section data-boxed data-shop-theme-form aria-labelledby="theme-h" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="theme-h" class="mb-2 text-sm font-semibold">{{ __('commerce::theme.title') }}</h2>
                <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('commerce::theme.note') }}</p>
                @if ($canManage)
                    <form method="POST" action="{{ route('commerce.shop.theme', $shop) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <x-ui.field name="theme_accent" :label="__('commerce::theme.accent')" :value="old('theme_accent', $shop->theme_accent)" :placeholder="__('commerce::theme.accent_example')" spellcheck="false" autocomplete="off" />
                        <div class="text-sm"><span class="block">{{ __('commerce::theme.logo') }}</span>
                            <x-ui.file-input name="logo" accept="image/jpeg,image/png,image/webp" :aria-label="__('commerce::theme.logo')" />
                        </div>
                        <div class="text-sm"><span class="block">{{ __('commerce::theme.banner') }}</span>
                            <x-ui.file-input name="banner" accept="image/jpeg,image/png,image/webp" :aria-label="__('commerce::theme.banner')" />
                        </div>
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::theme.save') }}</x-ui.button>
                    </form>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach (['logo', 'banner'] as $kind)
                            @if ($shop->{'theme_'.$kind.'_id'})
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('commerce.shop.theme.destroy', [$shop, $kind]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::theme.remove_'.$kind) }}</x-ui.button>
                                </form>
                            @endif
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- ⭐ D6খ — পণ্যের ফিড: Google Merchant Center / Facebook / TikTok-এ এই ঠিকানা দিন --}}
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 text-sm font-semibold">{{ __('commerce::shop.feed.title') }}</h2>
                <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('commerce::shop.feed.note') }}</p>
                @if ($shop->feed_token)
                    <p class="mb-2 break-all font-mono text-xs">{{ route('commerce.storefront.feed', [$shop->public_id, $shop->feed_token]) }}</p>
                    {{-- ⭐ গ্যাপ ৬৭ — একই ফিড CSV-তে --}}
                    <p class="mb-2 break-all font-mono text-xs" data-feed-csv>{{ route('commerce.storefront.feed_csv', [$shop->public_id, $shop->feed_token]) }}</p>
                @endif
                @if ($canManage)
                    <form method="POST" action="{{ route('commerce.shop.feed_token', $shop) }}">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ __($shop->feed_token ? 'commerce::shop.feed.rotate' : 'commerce::shop.feed.make') }}</x-ui.button>
                    </form>
                @endif
            </section>

            {{-- ⭐ গ্যাপ ৬ — হেডলেস API: অ্যাপ বা অন্য ফ্রন্টএন্ড দোকান পড়ে (শুধু পড়া); চাবি একবারই দেখানো --}}
            <section data-boxed aria-labelledby="api-h" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="api-h" class="mb-2 text-sm font-semibold">{{ __('commerce::shop.api.title') }}</h2>
                <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('commerce::shop.api.note') }}</p>
                @if (session('api_key'))
                    <p role="status" class="mb-2 text-sm font-semibold">{{ __('commerce::shop.api.copy_now') }}</p>
                    <p class="mb-2 break-all font-mono text-xs">{{ session('api_key') }}</p>
                @endif
                @if ($shop->api_key_hint)
                    <p class="mb-2 text-sm">{{ __('commerce::shop.api.on', ['hint' => $shop->api_key_hint]) }}</p>
                    <p class="mb-2 break-all font-mono text-xs">{{ route('api.commerce.storefront.products', $shop->public_id) }}</p>
                @endif
                @if ($canManage)
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('commerce.shop.api_key', $shop) }}">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __($shop->api_key_hint ? 'commerce::shop.api.rotate' : 'commerce::shop.api.make') }}</x-ui.button>
                        </form>
                        @if ($shop->api_key_hint)
                            <form method="POST" data-confirm="{{ __('core.sure.stop') }}" action="{{ route('commerce.shop.api_key_off', $shop) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::shop.api.turn_off') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>

            {{-- ⭐ D6গ — Facebook/Instagram আর TikTok: অর্ডারের খবর সার্ভার থেকে (চাবি কখনো ফেরত দেখানো নয়) --}}
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 text-sm font-semibold">{{ __('commerce::social.title') }}</h2>
                <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('commerce::social.note') }}</p>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach (\App\Modules\Commerce\Models\SocialChannel::KINDS as $kind)
                        @php($row = $socials->get($kind))
                        <form method="POST" action="{{ route('commerce.shop.social', [$shop, $kind]) }}" class="space-y-2 rounded-(--radius-field) border border-(--color-border) p-3">
                            @csrf
                            <h3 class="text-sm font-semibold">{{ __('commerce::social.kind.'.$kind) }}</h3>
                            <x-ui.field name="pixel_id" :label="__($kind === 'ga4' ? 'commerce::social.ga4_id' : 'commerce::social.pixel_id')" :value="$row?->pixel_id" maxlength="40" :disabled="! $canManage" />
                            <x-ui.field name="access_token" type="password" :label="__($kind === 'ga4' ? 'commerce::social.ga4_secret' : 'commerce::social.token')" :hint="$row ? __('commerce::social.token_kept') : null" maxlength="1000" autocomplete="off" :disabled="! $canManage" />
                            <x-ui.field name="test_code" :label="__('commerce::social.test_code')" :value="$row?->test_code" maxlength="40" :disabled="! $canManage" />
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="is_active" value="1" @checked($row?->is_active ?? true) @disabled(! $canManage)>
                                <span>{{ __('commerce::social.active') }}</span>
                            </label>
                            @if ($row)
                                <p class="text-xs text-(--color-ink-muted)">
                                    {{ __('commerce::social.last_sent') }}: {{ $row->last_sent_at?->format('d M Y H:i') ?? '—' }}
                                    @if ($row->last_error) · <span class="text-(--color-badge-danger-ink)">{{ $row->last_error }}</span>@endif
                                </p>
                            @endif
                            @if ($canManage)
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::social.save') }}</x-ui.button>
                            @endif
                        </form>
                    @endforeach
                </div>
            </section>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 text-sm font-semibold">{{ __('commerce::shop.section.status') }} · {{ __('commerce::shop.status.'.$status) }}</h2>
                @if ($status !== 'live' && $missing !== [])
                    <ul class="mb-3 list-disc ps-5 text-sm text-(--color-ink-muted)">
                        @foreach ($missing as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($canManage)
                    <div class="flex flex-wrap gap-2">
                        @if ($status !== 'live')
                            <form method="POST" action="{{ route('commerce.shop.live', $shop) }}">
                                @csrf
                                <x-ui.button type="submit" tone="primary">{{ __('commerce::shop.go_live') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($status !== 'closed')
                            <form method="POST" action="{{ route('commerce.shop.close', $shop) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::shop.close') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>
        @endunless
    </div>
</x-layouts.app>
