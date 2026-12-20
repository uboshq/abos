{{--
    পণ্য তৈরি ও সম্পাদনা — একটাই ফর্ম, দুই কাজে (One Form Standard)।
--}}
@php
    $isNew = ! $product->exists;
    // ⓘ দাম দুই দশমিকে দেখায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "0.0000 কেন") — ঘরে চার দশমিক রাখা থাকলে সেটাই, কিছু হারায় না
    $money2 = static fn ($v) => $v === null || $v === '' ? null
        : (bccomp(bcadd((string) $v, '0', 2), (string) $v, 4) === 0 ? bcadd((string) $v, '0', 2) : (string) $v);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('inventory::action.new_product') : $product->name() }}</x-slot:title>

    {{-- ⓘ আলাদা শিরোনামের সারি নেই — নাম পরিচয়ের বাক্সের মাথায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "এডিট লেখার উপরে এত ফাঁকা কেন"; এক পর্দায় পুরো ফর্ম) --}}

    {{-- enctype বাধ্যতামূলক — ছাড়া থাকলে ব্রাউজার শুধু ফাইলের নাম পাঠায়,
         সার্ভারে কোনো ত্রুটি হয় না, ছবিটা নীরবে হারায়। --}}
    <form method="POST"
          enctype="multipart/form-data"
          action="{{ $isNew ? route('inventory.product.store') : route('inventory.product.update', $product) }}"
          x-data="{ busy: false }"
          @submit="busy ? $event.preventDefault() : (busy = true)"
          class="space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        @if ($errors->any())
            <div role="alert" data-error-summary
                 class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                        text-(--color-badge-danger-ink)">
                <ul class="list-inside list-disc">
                    @foreach ($errors->messages() as $errorKey => $errorList)
                        @foreach ($errorList as $error)
                            <li data-error-for="{{ $errorKey }}">{{ $error }}</li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- ডান অর্ধেক আর খালি নয় — পরিচয় বাঁয়ে, দাম ও ছবি ডানে, পাশাপাশি।
             চওড়া পর্দায় (lg = এই থিমে ~১২৮০px) দুই কলাম, সরু পর্দায় একটার নিচে একটা। --}}
        <div class="grid items-start gap-4 lg:grid-cols-2">
        {{-- বাম কলাম: পরিচয়, তার নিচে পণ্য কীভাবে ধরা হবে (মালিক, ১৯ ডিসেম্বর ২০২৬: ফাঁকা জায়গা ভরে এক পর্দায় পুরোটা) --}}
        <div class="space-y-4">
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h1 data-page-title class="mb-3 text-lg font-semibold">
                {{ $isNew ? __('inventory::action.new_product') : __('inventory::action.edit') }}
                @unless ($isNew)<span class="text-sm font-normal text-(--color-ink-muted)">· {{ $product->code }}</span>@endunless
                <span class="sr-only">— {{ __('inventory::section.identity') }}</span>
            </h1>

            {{-- ⭐ সারির ক্রম (মালিক, ১৯ ডিসেম্বর ২০২৬): কোড | বারকোড · ইংরেজি নাম | বাংলা নাম · ব্র্যান্ড, শ্রেণি, দেশ, একক এক সারিতে --}}
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="xl:col-span-2">
                <x-ui.field name="code" :label="__('inventory::field.code')"
                            :value="old('code', $product->code)"
                            :hint="$isNew ? __('inventory::message.code_auto') : null" />
                </div>

                {{-- বারকোড — কাউন্টারে স্ক্যানার এই নম্বরটাই পাঠায়। ⭐ পাশে "বানান" — গায়ে বারকোড না থাকলে দোকানের নিজের EAN-13 (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
                <div class="xl:col-span-2 flex items-start gap-2" x-data="barcodeMaker({ url: @js(route('inventory.product.barcode.next')) })">
                    <div class="min-w-0 flex-1">
                    <x-ui.field name="barcode" :label="__('inventory::field.barcode')"
                                :value="old('barcode', $product->barcode)"
                                :hint="__('inventory::message.barcode_hint')" />
                    </div>
                    @can('create', \App\Modules\Inventory\Models\Product::class)
                        <button type="button" class="mt-6 min-h-(--spacing-touch) shrink-0 rounded-(--radius-field) border border-(--color-border) px-3 text-sm font-medium hover:bg-(--color-surface-muted)"
                                @click="make()" :disabled="busy" data-barcode-make>{{ __('inventory::action.make_barcode') }}</button>
                    @endcan
                </div>

                <div class="xl:col-span-2">
                <x-ui.field name="name_en" :label="__('inventory::field.product_name_en')"
                            :value="old('name_en', $product->name_en)" required />
                </div>

                <div class="xl:col-span-2">
                <x-ui.field name="name_bn" :label="__('inventory::field.product_name_bn')"
                            :value="old('name_bn', $product->name_bn)" />
                </div>

                {{-- ⭐ রং — লেবেলে, তালিকায়, ছাঁকনিতে আসে; খালি রাখা যায় (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
                <x-ui.field name="variant_label" :label="__('inventory::field.colour')" maxlength="40"
                            :value="old('variant_label', $product->variant_label)" :hint="__('inventory::field.colour_hint')" />

                {{-- ⭐ কমার্স গ্যাপ ৬৬ — ওজন (গ্রাম); অনলাইনে ডেলিভারির ওজনের ধাপে লাগে --}}
                <x-ui.field name="weight_grams" type="number" min="1" max="1000000" step="1" inputmode="numeric" :label="__('inventory::field.weight_grams')"
                            :value="old('weight_grams', $product->weight_grams)" :hint="__('inventory::message.weight_hint')" />

                {{--
                    ব্র্যান্ড ও শ্রেণি — বাছাই, টাইপ করা নয়।

                    আগে দুইটাই মুক্ত লেখার ঘর ছিল, আর তাতে একই ব্র্যান্ড
                    কয়েক বানানে বসত ("Nestle", "nestle", "নেসলে")। রোজকার
                    কাজে কেউ টের পেত না — পাতায় লেখাটা ঠিকই দেখাত। টের
                    পাওয়া যেত ব্র্যান্ড ধরে বিক্রয় খুললে: এক ব্র্যান্ড চার
                    সারিতে ভাগ, প্রতিটার অঙ্ক আসলের এক-চতুর্থাংশ।

                    তালিকায় না থাকলে সেটিংস থেকে যোগ করতে হয়, আর সেটাই
                    ঠিক: নতুন একটা ব্র্যান্ড বসানো একটা সিদ্ধান্ত, টাইপো
                    নয়।
                --}}
                {{-- ⭐ ব্র্যান্ড, শ্রেণি, দেশ, একক — যতগুলো আছে ততগুলো মিলে পুরো চওড়া জুড়ে (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
                <div class="grid gap-3 sm:col-span-2 xl:col-span-4 sm:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]" data-product-kind-row>
                {{-- ⭐ "+" কেবল Managio-তে, মাস্টার-তালিকার চাবিওয়ালার (নমুনা ২, পর্দা ৪); ABOS/আদিতে আগের মতোই সেটিংস থেকে --}}
                @php $quickAdd = config('abos.edition') === 'managio' && auth()->user()?->can('master_data.manage'); @endphp
                @if ($brandOn)
                    <div class="flex flex-col gap-1">
                    <x-ui.select name="brand_id" :label="__('inventory::field.brand')"
                                 :options="$brands->mapWithKeys(fn ($b) => [$b->id => $b->name()])"
                                 :selected="$product->brand_id"
                                 placeholder="-" />
                    @if ($quickAdd)
                        @include('inventory::product.partials.quick-add', ['kind' => 'brand', 'target' => 'brand_id'])
                    @endif
                    </div>
                @endif

                <div class="flex flex-col gap-1">
                <x-ui.select name="category_id" :label="__('inventory::field.category')"
                             :options="$categories->mapWithKeys(fn ($c) => [$c->id => $c->name()])"
                             :selected="$product->category_id"
                             placeholder="-" />
                @if ($quickAdd)
                    @include('inventory::product.partials.quick-add', ['kind' => 'category', 'target' => 'category_id'])
                @endif
                </div>

                {{-- ⭐ সাব-ক্যাটাগরি আর প্রস্তুতকারক কোম্পানি (মালিক, ১৬ ডিসেম্বর ২০২৬) — তালিকা মাস্টার ডাটায় --}}
                @if (($subCategories ?? collect())->isNotEmpty())
                    <x-ui.select name="sub_category_id" :label="__('inventory::field.sub_category')"
                                 :options="$subCategories->mapWithKeys(fn ($c) => [$c->id => $c->name()])"
                                 :selected="$product->sub_category_id"
                                 placeholder="-" />
                @endif
                @if (($manufacturers ?? collect())->isNotEmpty())
                    <x-ui.select name="manufacturer_id" :label="__('inventory::field.manufacturer')"
                                 :options="$manufacturers->mapWithKeys(fn ($m) => [$m->id => $m->name()])"
                                 :selected="$product->manufacturer_id"
                                 placeholder="-" />
                @endif
                @if (($importers ?? collect())->isNotEmpty())
                    <x-ui.select name="importer_id" :label="__('inventory::field.importer')"
                                 :options="$importers->mapWithKeys(fn ($m) => [$m->id => $m->name()])"
                                 :selected="$product->importer_id"
                                 placeholder="-" />
                @endif
                @if (($hsCodes ?? collect())->isNotEmpty())
                    <x-ui.select name="hs_code_id" :label="__('inventory::field.hs_code')"
                                 :options="$hsCodes->mapWithKeys(fn ($h) => [$h->id => $h->code.' — '.$h->name()])"
                                 :selected="$product->hs_code_id"
                                 placeholder="-" />
                @endif
                @if (($countries ?? collect())->isNotEmpty())
                    <x-ui.select name="origin_country_id" :label="__('inventory::field.origin_country')"
                                 :options="$countries->mapWithKeys(fn ($c) => [$c->id => $c->name()])"
                                 :selected="$product->origin_country_id"
                                 placeholder="-" />
                @endif

                <x-ui.select name="unit_id" :label="__('inventory::field.unit')"
                             :options="$units->mapWithKeys(fn ($u) => [$u->id => $u->name()])"
                             :selected="$product->unit_id"
                             placeholder="-" />
                </div>

                {{-- ⭐ কোন শাখায় বিক্রি হয় (৩০ সেপ্টেম্বর ২০২৬, মালিকের সিদ্ধান্ত খ)।
                     কোনোটা না বাছলে সব শাখায়। ⓘ `branch_table` — খালি চেকবক্স ব্রাউজার পাঠায় না,
                     তাই "সব শাখা" আর "ছোঁয়া হয়নি" আলাদা করার সংকেত। --}}
                @if (($branches ?? collect())->count() > 1)
                    @php $chosen = collect(old('branch_ids', $product->exists ? $product->branches->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all(); @endphp
                    <fieldset class="sm:col-span-2 xl:col-span-4" data-product-branches>
                        <legend class="mb-1 text-sm font-medium">{{ __('inventory::field.sold_in_branches') }}</legend>
                        <input type="hidden" name="branch_table" value="1">
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach ($branches as $branch)
                                <label class="inline-flex items-center gap-1.5 text-sm">
                                    <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked(in_array($branch->id, $chosen, true))>
                                    {{ $branch->name() }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('inventory::field.sold_in_branches_hint') }}</p>
                        @error('branch_ids') <p class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                    </fieldset>
                @endif
            </div>
        </section>

        {{-- ⭐ পণ্য কীভাবে ধরা হবে — ক্রম মালিকের (১৯ ডিসেম্বর ২০২৬): পিসের নম্বর → লট → পরিদর্শন → সেবা।
             ⓘ নম্বরের ধরন নিজে থেকে "সিরিয়াল"; শ্রেণি মোবাইল হলে IMEI ([[productTracking]])। --}}
        @php
            $mobileIds = $categories->filter(fn ($c) => \App\Modules\Inventory\Models\Product::isPhoneCategory($c))->pluck('id')->values()->all();
            // ⛔ নম্বর-ধরা পুরনো পণ্যের ধরন নিজে বদলায় না (খালি = IMEI, [[ProductService]]-এর তালার মতোই)
            $kindFixed = old('serial_kind') !== null || ($product->exists && (bool) $product->track_serial);
            $serialKind = (string) old('serial_kind', $kindFixed ? ($product->serial_kind ?? 'imei') : ($product->serial_kind ?? ''));
            $lotsAlways = (bool) app(\App\Core\Services\SettingsService::class)->get('inventory.lots_always', true);
        @endphp
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-product-tracking
                 x-data="productTracking({ serial: @js((bool) old('track_serial', $product->track_serial ?? false)), kind: @js($serialKind), mobile: @js($mobileIds), fixed: @js($kindFixed) })">
            <h2 class="mb-2 font-semibold">{{ __('inventory::field.tracking') }}</h2>
            <div class="grid gap-x-4 sm:grid-cols-2">
                {{-- ১) প্রতিটা পিসের নম্বর — ⚠️ ডিফল্ট বন্ধ (চাল-ডালের বস্তায় নম্বর লাগে না) --}}
                <div>
                    <label class="flex min-h-(--spacing-touch) items-start gap-2 text-sm">
                        <input type="hidden" name="track_serial" value="0">
                        <input type="checkbox" name="track_serial" value="1" class="mt-0.5 size-4" x-model="serial"
                               @checked(old('track_serial', $product->track_serial ?? false))>
                        <span>
                            {{ __('inventory::field.track_serial') }}
                            <span class="mt-0.5 block text-2xs text-(--color-ink-muted)">{{ __('inventory::message.track_serial_hint') }}</span>
                        </span>
                    </label>
                    <fieldset class="ms-6 mt-1 flex flex-wrap gap-x-4 text-sm" x-show="serial" x-cloak data-serial-kind>
                        <legend class="sr-only">{{ __('inventory::field.serial_kind') }}</legend>
                        @foreach (['serial', 'imei'] as $kind)
                            <label class="flex min-h-(--spacing-touch) items-center gap-2">
                                <input type="radio" name="serial_kind" value="{{ $kind }}" class="size-4" x-model="kind" @change="chose()" @checked($serialKind === $kind)>
                                <span>{{ __('inventory::field.serial_kind_'.$kind) }}</span>
                            </label>
                        @endforeach
                        @error('serial_kind')<p class="w-full text-xs text-(--color-danger)" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                </div>

                {{-- ⭐ লট ধরা হবে কি না — মালিকের নিয়ম, ২৩ সেপ্টেম্বর ২০২৬।

                 ⓘ তাঁর কথা: *"লট ছাড়া মাল ঢুকবেও না, বেরোবেও না"*। লট মানে
                 একসাথে আসা মালের একটা চালান, যার নিজের মেয়াদ আছে।

                 ⚠️ ঘরটা আগস্ট থেকেই টেবিলে ছিল, কিন্তু **কোনো পর্দা ওটা
                 ছুঁত না** — অর্থাৎ সুইচটা বাস্তবে ছিলই না, আর লাইভের ১৭৭টা
                 পণ্যের একটাতেও লট চালু হয়নি।

                 ⓘ দুইটা জিনিস এর উপর দাঁড়িয়ে: মেয়াদ ধরা (আর রিকল), আর
                 ফ্রি মালের অনুপাত — কোন লটে কত ফ্রি এসেছিল। --}}
                {{-- ২) লট — ⛔ ABOS/আদি (ডিপো) সুইচ চালু: সবসময় লট; Managio-র দোকানে সুইচ বন্ধ: পণ্য নিজে বাছে (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
                <label class="flex min-h-(--spacing-touch) items-start gap-2 text-sm">
                    @if ($lotsAlways)
                        <input type="hidden" name="track_batch" value="1">
                        <input type="checkbox" class="mt-0.5 size-4" checked disabled aria-disabled="true">
                    @else
                        <input type="hidden" name="track_batch" value="0">
                        <input type="checkbox" name="track_batch" value="1" class="mt-0.5 size-4" @checked(old('track_batch', $isNew ? \App\Core\Support\Edition::isNot('managio') : (bool) $product->track_batch))>
                    @endif
                    <span>
                        {{ __('inventory::field.track_batch') }}
                        <span class="mt-0.5 block text-2xs text-(--color-ink-muted)">{{ __('inventory::message.track_batch_hint') }}</span>
                    </span>
                </label>

                {{-- ৩) পরিদর্শন — পণ্য ধরে ধরে, ⚠️ ডিফল্ট বন্ধ --}}
                <label class="flex min-h-(--spacing-touch) items-start gap-2 text-sm">
                    <input type="hidden" name="qc_required" value="0">
                    <input type="checkbox" name="qc_required" value="1" class="mt-0.5 size-4"
                           @checked(old('qc_required', $product->qc_required ?? false))>
                    <span>
                        {{ __('inventory::field.qc_required') }}
                        <span class="mt-0.5 block text-2xs text-(--color-ink-muted)">{{ __('inventory::message.qc_required_hint') }}</span>
                    </span>
                </label>

                {{-- ৪) সেবা পণ্য — মজুদ নেই (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)। ⛔ চলাচল বা বিক্রি হয়ে গেলে সার্ভার বদল আটকায়। --}}
                <label class="flex min-h-(--spacing-touch) items-start gap-2 text-sm">
                    <input type="hidden" name="is_service" value="0">
                    <input type="checkbox" name="is_service" value="1" class="mt-0.5 size-4"
                           @checked(old('is_service', $product->is_service ?? false))>
                    <span>
                        {{ __('inventory::field.is_service') }}
                        <span class="mt-0.5 block text-2xs text-(--color-ink-muted)">{{ __('inventory::message.is_service_hint') }}</span>
                    </span>
                </label>
            </div>
        </section>
        </div>

        {{-- ডান কলাম: দাম (মার্জিন/মার্কআপ) ও ছবি --}}
        @php $showCost = \App\Core\Security\FieldSecurity::visible($product, 'purchase_price'); @endphp
        <div class="space-y-4">

        {{--
            দাম — ক্রয়, বিক্রয়, আর দুইটা শতাংশ।

            মার্কআপ = ক্রয়ের উপরে কত চড়ল · মার্জিন = বিক্রয়ের কত অংশ লাভ —
            দুইটা আলাদা সংখ্যা। যেকোনো একটা ঘর লিখলে বাকিগুলো নিজে বসে।

            ⚠️ শতাংশ দুইটা কোনো কলাম নয় — জমা পড়ে কেবল ক্রয় ও বিক্রয় দর।
            কলামে বসালে দর একবার বদলানোর পর সংখ্যাটা পুরনো হয়ে তালিকা মিথ্যা
            বলত। সূত্রটা একই bcmath-এ সার্ভারেও (App\Modules\Inventory\Support\
            Margin) — তালিকা-পর্দা-ফর্ম সবাই এক জায়গা থেকে গোনে।

            নিচের JS ওই সূত্রেরই যমজ; ব্যবহারকারী যে ঘরটা শেষ লিখলেন সেটাই
            ধ্রুব, বাকিগুলো কেবল আঁকা — নাহলে ট্যাব চাপলেই সংখ্যা নাচত।
        --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4"
                 @if ($showCost)
                 x-data="productPricing({
                     cost: @js((string) old('purchase_price', $money2($product->purchase_price))),
                     sale: @js((string) old('sale_price', $money2($product->sale_price))),
                     wsale: @js((string) old('wholesale_price', $money2($product->wholesale_price))),
                 })"
                 @endif>
            <h2 class="mb-3 font-semibold">{{ __('inventory::section.pricing') }}</h2>

            {{-- ⭐ তিন সারি (মালিক, ১৯ ডিসেম্বর ২০২৬): ক্রয় · পুনঃক্রয় · আনলোড | বিক্রয় · মার্কআপ · মার্জিন · পাইকারি দর |
                 পাইকারি মার্কআপ · পাইকারি মার্জিন · ভ্যাট — শতাংশের ঘর ছোট, ভ্যাট পরিচয় থেকে এখানে, যাতে পুরো ফর্ম এক পর্দায় --}}
            @php $taxOptions = $taxes->mapWithKeys(fn ($t) => [$t->id => $t->name()]); @endphp
            @if ($showCost)
                <div class="grid gap-3 sm:grid-cols-12">
                    {{-- inputmode="decimal" — টাকার ঘরে ফোনে সংখ্যার কী-বোর্ড --}}
                    <div class="sm:col-span-4">
                    <x-ui.field name="purchase_price" type="number" step="0.0001" inputmode="decimal"
                                :label="__('inventory::field.purchase_price')"
                                :value="old('purchase_price', $money2($product->purchase_price))"
                                x-model="cost" @input="fromPrices()" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="reorder_level" type="number" step="0.0001" inputmode="decimal"
                                :label="__('inventory::field.reorder_level')"
                                :value="old('reorder_level', $product->reorder_level)" numeric />
                    </div>
                    {{-- ⭐ কার্টনপ্রতি আনলোড দর (মালিক, ১৮ নভেম্বর ২০২৬); খালি = সাধারণ দরে সমান ভাগ ([[UnloadingSplit]]) --}}
                    <div class="sm:col-span-4">
                    <x-ui.field name="unload_rate" type="number" step="0.01" min="0" inputmode="decimal"
                                :label="__('inventory::field.unload_rate')"
                                :value="old('unload_rate', $product->unload_rate)" numeric />
                    </div>

                    <div class="sm:col-span-4">
                    <x-ui.field name="sale_price" type="number" step="0.0001" inputmode="decimal"
                                :label="__('inventory::field.sale_price')"
                                :value="old('sale_price', $money2($product->sale_price))"
                                x-model="sale" @input="fromPrices()" numeric />
                    </div>
                    {{-- markup_pct/margin_pct জমা পড়ে না — ProductRequest ওগুলো চেনে না; শুধু হিসাবের ঘর। --}}
                    <div class="sm:col-span-4">
                    <x-ui.field name="markup_pct" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.markup')"
                                x-model="markup" @input="fromMarkup()" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="margin_pct" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.margin')"
                                x-model="margin" @input="fromMargin()" numeric />
                    </div>

                    <div class="sm:col-span-4">
                    <x-ui.field name="wholesale_price" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.wholesale_price')"
                                :value="old('wholesale_price', $money2($product->wholesale_price))"
                                x-model="wsale" @input="fromWPrices()" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="wholesale_markup_pct" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.wholesale_markup')"
                                x-model="wmarkup" @input="fromWMarkup()" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="wholesale_margin_pct" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.wholesale_margin')"
                                x-model="wmargin" @input="fromWMargin()" numeric />
                    </div>

                    <div class="sm:col-span-4">
                    <x-ui.select name="tax_id" :label="__('inventory::field.tax')" :options="$taxOptions"
                                 :selected="$product->tax_id" placeholder="-" />
                    </div>
                </div>
                <p class="mt-2 text-2xs text-(--color-ink-muted)">{{ __('inventory::message.markup_hint') }} · {{ __('inventory::message.margin_hint') }} · {{ __('inventory::message.wholesale_hint') }}</p>
            @else
                {{-- ক্রয় দর দেখার অনুমতি নেই — তখন মার্কআপ/মার্জিন অর্থহীন, তাই কেবল দুই বিক্রয় দর। --}}
                <div class="grid gap-3 sm:grid-cols-12">
                    <div class="sm:col-span-4">
                    <x-ui.field name="sale_price" type="number" step="0.0001" inputmode="decimal"
                                :label="__('inventory::field.sale_price')"
                                :value="old('sale_price', $money2($product->sale_price))" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="wholesale_price" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.wholesale_price')"
                                :value="old('wholesale_price', $money2($product->wholesale_price))" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.select name="tax_id" :label="__('inventory::field.tax')" :options="$taxOptions"
                                 :selected="$product->tax_id" placeholder="-" />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="reorder_level" type="number" step="0.0001" inputmode="decimal"
                                :label="__('inventory::field.reorder_level')"
                                :value="old('reorder_level', $product->reorder_level)" numeric />
                    </div>
                    <div class="sm:col-span-4">
                    <x-ui.field name="unload_rate" type="number" step="0.01" min="0" inputmode="decimal"
                                :label="__('inventory::field.unload_rate')"
                                :value="old('unload_rate', $product->unload_rate)" numeric />
                    </div>
                </div>
            @endif

            {{-- ⭐ ওষুধের তথ্য — কেবল ফার্মেসি-ধরন চালু থাকলে, বা পণ্যে আগে থেকেই থাকলে (18 Dec 2026; [[CounterFeatures]]) --}}
            @if (app(\App\Core\Contracts\CounterKinds::class)->isPharmacy(\App\Core\Support\ViewedBranch::one()) || filled($product->generic_name ?? null))
                <fieldset class="mt-3 rounded-lg border border-(--color-border) p-3" data-medicine-fields>
                    <legend class="px-1 text-sm font-semibold">{{ __('inventory::field.medicine') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-sm">{{ __('inventory::field.generic_name') }}
                            <input type="text" name="generic_name" maxlength="160" class="mt-1 w-full" value="{{ old('generic_name', $product->generic_name ?? '') }}" placeholder="Paracetamol" list="md-generics"></label>
                        <label class="text-sm">{{ __('inventory::field.strength') }}
                            <input type="text" name="strength" maxlength="60" class="mt-1 w-full" value="{{ old('strength', $product->strength ?? '') }}" placeholder="500 mg" list="md-strengths"></label>
                        {{-- ⭐ ফর্ম, জেনেরিক আর শক্তির তালিকা মাস্টার ডাটা থেকে (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                        <label class="text-sm">{{ __('inventory::field.dosage_form') }}
                            <select name="dosage_form_id" class="mt-1 w-full">
                                <option value="">-</option>
                                @foreach ($dosageForms ?? [] as $form)
                                    <option value="{{ $form->id }}" @selected((string) old('dosage_form_id', $product->dosage_form_id ?? '') === (string) $form->id)>{{ $form->name() }}</option>
                                @endforeach
                            </select></label>
                        <label class="text-sm">{{ __('inventory::field.mrp') }}
                            <input type="number" step="0.01" min="0" name="mrp" class="mt-1 w-full tabular-nums" value="{{ old('mrp', $product->mrp ?? '') }}"></label>
                        <label class="text-sm">{{ __('inventory::field.pack_size') }}
                            <input type="number" step="1" min="1" max="1000" name="pack_size" class="mt-1 w-full tabular-nums" value="{{ old('pack_size', $product->pack_size ?? '') }}"></label>
                    </div>
                    <datalist id="md-generics">@foreach ($genericList ?? [] as $g)<option value="{{ $g }}"></option>@endforeach</datalist>
                    <datalist id="md-strengths">@foreach ($strengthList ?? [] as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
                    <label class="mt-2 flex items-center gap-2 text-sm">
                        <input type="hidden" name="rx_required" value="0">
                        <input type="checkbox" name="rx_required" value="1" class="size-4" @checked(old('rx_required', (bool) ($product->rx_required ?? false)))>
                        <span>{{ __('inventory::field.rx_required') }}</span>
                    </label>
                </fieldset>
            @endif

        </section>

        {{-- ── পরিকল্পনা ────────────────────────────────────────────────
             ⭐ ২৪ সেপ্টেম্বর ২০২৬। ⓘ `reorder_level` বলে **কখন** কিনতে
             হবে; এই তিনটা বলে **কতটা** আর **কত আগে**।

             ⚠️ তিনটাই ঐচ্ছিক, আর খালি মানে "বলা নেই" — ⛔ শূন্য নয়।
             শূন্য ধরলে প্রতিটা পণ্যের সর্বোচ্চ মজুদ শূন্য হত, আর গোটা
             গুদাম চিরকাল "অতিরিক্ত" দেখাত। --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            {{-- ⓘ শিরোনাম আর ব্যাখ্যা এক লাইনে — জায়গা বাঁচে (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
            <h2 class="mb-3 font-semibold">{{ __('inventory::section.planning') }}
                <span class="ms-2 text-xs font-normal text-(--color-ink-muted)">{{ __('inventory::message.planning_hint') }}</span></h2>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <x-ui.field name="max_level" type="number" step="0.01"
                            :label="__('inventory::field.max_level')"
                            :value="old('max_level', $product->max_level)" />

                <x-ui.field name="reorder_qty" type="number" step="0.01"
                            :label="__('inventory::field.reorder_qty')"
                            :value="old('reorder_qty', $product->reorder_qty)" />

                <x-ui.field name="lead_days" type="number" step="1" min="0"
                            :label="__('inventory::field.lead_days')"
                            :value="old('lead_days', $product->lead_days)" />
            </div>
        </section>

        {{-- পণ্যের ছবি — সংরক্ষণ ও যাচাই ব্যাকএন্ডে (A3)। এখানে কেবল ঘর;
             নাম product_image, আর ফর্মে enctype (উপরে) — নাহলে নীরবে হারাত। --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            {{-- ⓘ "ছবি" শিরোনাম নেই — "ছবি বাছুন" লেখাটাই বলে দেয় (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
            <h2 class="sr-only">{{ __('inventory::section.image') }}</h2>

            {{-- বর্তমান ছবি — storage/app/private-এ, তাই attachment.download রুট
                 দিয়ে (asset() নয়): ওই রুট আগে অনুমতি যাচাই করে, নাহলে URL অনুমান
                 করেই অন্য কোম্পানির লোক ছবি দেখত (বহু-টেন্যান্ট)। সম্পর্কটা A3-এর। --}}
            @if (! $isNew && $product->primaryImage)
                <img src="{{ route('attachment.download', $product->primaryImage) }}"
                     alt="{{ $product->name() }}"
                     class="mb-3 size-(--spacing-thumb) rounded-(--radius-field) border border-(--color-border) object-cover" />
            @endif

            <label for="product_image" class="mb-1 block text-sm font-medium">
                {{ __('inventory::message.image_label') }}
            </label>
            <input id="product_image" name="product_image" type="file"
                   accept="image/jpeg,image/png,image/webp"
                   {{-- `face`, `paper` নয়: পণ্যের ছবি কাগজ নয়, তাই সোজা
                        করার কিছু নেই। ⓘ তালিকা ও কার্ডে ওটা বর্গাকারে বসে
                        ([[components/ui/table]]), তাই ব্যবহারকারী নিজেই ঠিক
                        করেন ছবির কোন অংশটা ঐ বর্গে থাকবে। --}}
                   x-on:change="$store.scanner.begin($el, 'face')"
                   class="w-full rounded-(--radius-field) border border-(--color-border)
                          bg-(--color-surface-card) px-3 py-2 text-sm
                          file:mr-3 file:rounded-(--radius-field) file:border-0
                          file:bg-(--color-surface-app) file:px-3 file:py-1 file:text-sm" />
            @error('product_image')
                <p class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p>
            @enderror
            <p class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('inventory::message.image_hint') }}</p>
        </section>

        </div>
        </div>

        {{-- প্যাকের টেবিল — পুরো চওড়ায়, কারণ সারিতে সাতটা ঘর
             ([[product.partials.packs]]) --}}
        @include('inventory::product.partials.packs')

        <x-ui.custom-fields :record="$product" />

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary"
                         ::class="busy && 'pointer-events-none opacity-70'">
                {{ __('core.action.save') }}
            </x-ui.button>

            <x-ui.button tone="secondary"
                         :href="$isNew ? route('inventory.product.index') : route('inventory.product.show', $product)">
                {{ __('core.action.cancel') }}
            </x-ui.button>
        </div>
    </form>
</x-layouts.app>
