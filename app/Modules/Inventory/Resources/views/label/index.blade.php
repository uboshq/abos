{{--
    লেবেল ছাপা — কোন পণ্যের, কয়টা করে।

    ── এক পর্দায় সব (মালিক, MRG, ২০ ডিসেম্বর ২০২৬) ─────────────────────
    উপরে খোঁজা, তার ঠিক নিচে এক সারিতে ছাপার নিয়ন্ত্রণ (কাগজ · কয় কপি · লেবেলে কী · নমুনা · ছাপুন), তারপর বাছাইয়ের
    সারি (সব · কিছু না · শুধু বাছাগুলো · শ্রেণি/ব্র্যান্ডের চিপ), আর নিচে নিজে-স্ক্রল-করা তালিকা — তাই ১৯২০×১০৮০-এ
    ছাপার বোতাম সবসময় চোখে থাকে। ⓘ খুঁজলে সারি লুকায়, বাছাই হারায় না: বাছা আর কয়টা ফর্মের নিজের ঘরে
    ([[label-picker.js]])। ⛔ ছাপার নকশা ([[print.labels]]) মালিকের "done" — এখানে কেবল পাতার নিয়ন্ত্রণ।
--}}
@php
    use App\Modules\Inventory\Http\Controllers\LabelController;
    use App\Core\Support\Money;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::label.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('inventory::label.title')"
                          :subtitle="__('inventory::label.subtitle')" />
    </x-slot:header>

    {{-- ⭐ দুই ট্যাব — স্টকে আছে (যতটা মজুদ ততটা স্টিকার) আর সব পণ্য (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
    <nav class="mb-3 flex gap-2" aria-label="{{ __('inventory::label.title') }}">
        @foreach (['stock' => __('inventory::label.tab_stock'), 'all' => __('inventory::label.tab_all')] as $key => $name)
            <a href="{{ route('inventory.label.index', $key === 'all' ? ['tab' => 'all'] : []) }}"
               @if ($tab === $key) aria-current="page" @endif
               class="rounded-full border px-4 py-1.5 text-sm font-medium {{ $tab === $key ? 'border-(--color-brand-600) bg-(--color-brand-600) text-white' : 'border-(--color-border) bg-(--color-surface-card) text-(--color-ink) hover:bg-(--color-surface-hover)' }}">{{ $name }}</a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('inventory.label.print.post') }}" target="_blank"
          x-data="labelPicker" data-mode="{{ $tab === 'stock' ? 'stock' : 'fixed' }}" data-price="{{ $defaultPrice ? '1' : '0' }}"
          data-summary="{{ __('inventory::label.summary') }}" class="space-y-3" data-label-picker>
        @csrf
        <input type="hidden" name="fields" value="1">

        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3">
            {{-- ১) খোঁজা — নাম, কোড, বারকোড, ব্র্যান্ড, শ্রেণি --}}
            <label class="block" for="label-search">
                <span class="sr-only">{{ __('inventory::label.search') }}</span>
                <input id="label-search" type="search" x-model="q" @input="refresh" autocomplete="off" data-label-search
                       placeholder="{{ __('inventory::label.search_placeholder') }}"
                       class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm">
            </label>

            {{-- ২) ছাপার এক সারি — কাগজ · কয় কপি · লেবেলে কী · নমুনা · ছাপুন --}}
            <div class="flex flex-wrap items-end gap-x-5 gap-y-3 xl:flex-nowrap" data-label-print-row>
                <div class="w-44 shrink-0">
                    <x-ui.select name="paper" :label="__('inventory::label.paper')" :options="$papers" :selected="$defaultPaper" @change="paperChanged" />
                </div>

                <fieldset class="shrink-0 text-sm" data-label-copies>
                    <legend class="mb-1">{{ __('inventory::label.copies_mode') }}</legend>
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-1.5"><input type="radio" value="stock" x-model="mode" @change="modeChanged" class="size-4"> {{ __('inventory::label.copies_stock') }}</label>
                        <label class="flex items-center gap-1.5"><input type="radio" value="fixed" x-model="mode" @change="modeChanged" class="size-4"> {{ __('inventory::label.copies_fixed') }}</label>
                        <input type="number" name="copies" min="1" max="200" value="1" x-model="copies" @input="refresh"
                               aria-label="{{ __('inventory::label.copies') }}" title="{{ __('inventory::label.copies_hint') }}"
                               class="w-16 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-end tabular">
                    </div>
                </fieldset>

                <fieldset class="shrink-0 text-sm" data-label-fields>
                    <legend class="mb-1">{{ __('inventory::label.on_label') }}</legend>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-1.5"><input type="checkbox" name="show_shop" value="1" x-model="showShop" checked class="size-4"> {{ __('inventory::label.f_shop') }}</label>
                        <label class="flex items-center gap-1.5"><input type="checkbox" name="show_name" value="1" x-model="showName" checked class="size-4"> {{ __('inventory::label.f_name') }}</label>
                        <label class="flex items-center gap-1.5" title="{{ __('inventory::label.price_note') }}"><input type="checkbox" name="price" value="1" x-model="showPrice" @checked($defaultPrice) class="size-4"> {{ __('inventory::label.f_price') }}</label>
                        <label class="flex items-center gap-1.5 text-(--color-ink-muted)" title="{{ __('inventory::label.barcode_always') }}"><input type="checkbox" checked disabled class="size-4"> {{ __('inventory::label.f_barcode') }}</label>
                    </div>
                </fieldset>

                {{-- ছোট নমুনা — প্রথম বাছা পণ্য দিয়ে; আসল মাপ-নকশা ছাপায় ([[print.labels]]) --}}
                <figure class="shrink-0" data-label-preview>
                    <figcaption class="mb-1 text-xs text-(--color-ink-muted)">{{ __('inventory::label.preview') }}</figcaption>
                    <div x-show="sticker" class="flex aspect-[38/25] w-36 flex-col items-center justify-center overflow-hidden rounded-sm border border-(--color-border) bg-white px-1 text-center leading-tight text-black">
                        <span x-show="showShop" class="truncate text-[8px] font-bold uppercase">{{ \Illuminate\Support\Str::limit($shop, 28, '') }}</span>
                        <span x-show="showName" x-text="sampleName" class="w-full truncate text-[9px] font-bold"></span>
                        <span class="my-0.5 h-3 w-4/5 bg-[repeating-linear-gradient(90deg,currentColor_0_1px,transparent_1px_3px)]" aria-hidden="true"></span>
                        <span x-text="sampleCode" class="text-[8px] font-bold tracking-wide"></span>
                        <span x-show="showPrice" x-text="samplePrice" class="text-[10px] font-bold"></span>
                    </div>
                    <div x-show="sheet" class="grid w-36 grid-cols-3 gap-0.5 rounded-sm border border-(--color-border) bg-white p-1" title="{{ __('inventory::label.preview_sheet') }}">
                        @for ($i = 0; $i < 6; $i++)
                            <span class="h-4 rounded-[1px] border border-dashed border-(--color-border)"></span>
                        @endfor
                    </div>
                </figure>

                <div class="ms-auto flex shrink-0 flex-col items-end gap-1" data-label-go>
                    <span class="text-sm font-semibold tabular" x-text="summary" data-label-summary></span>
                    <x-ui.button type="submit" tone="primary" icon="printer" ::disabled="nothing">{{ __('core.print.print') }}</x-ui.button>
                    <span class="text-xs text-(--color-ink-muted)">{{ __('inventory::label.opens_in_new_tab') }}</span>
                </div>
            </div>

            {{-- ৩) বাছাই — সব · কিছু না · শুধু বাছাগুলো · শ্রেণি/ব্র্যান্ড ধরে --}}
            <div class="flex flex-wrap items-center gap-2 border-t border-(--color-border) pt-3 text-sm" data-label-select-row>
                <x-ui.button type="button" tone="secondary" @click="selectAll" data-label-all>{{ __('inventory::label.select_all') }}</x-ui.button>
                <x-ui.button type="button" tone="secondary" @click="selectNone" data-label-none-btn>{{ __('inventory::label.select_none') }}</x-ui.button>
                <x-ui.button type="button" tone="secondary" @click="toggleOnly" ::aria-pressed="onlyChosen" data-label-only>{{ __('inventory::label.only_chosen') }}</x-ui.button>
                @foreach (['category' => [$categories, __('inventory::label.by_category')], 'brand' => [$brands, __('inventory::label.by_brand')]] as $kind => [$groups, $title])
                    @if ($groups !== [])
                        <span class="ms-2 text-xs text-(--color-ink-muted)" title="{{ __('inventory::label.group_hint') }}">{{ $title }}:</span>
                        <div class="flex max-w-full gap-1.5 overflow-x-auto pb-0.5" data-label-groups="{{ $kind }}">
                            @foreach ($groups as $key => $g)
                                <button type="button" @click="toggleGroup" data-label-group data-kind="{{ $kind }}" data-value="{{ $key }}" aria-pressed="false"
                                        class="shrink-0 rounded-full border border-(--color-border) px-3 py-1 text-xs aria-pressed:border-(--color-brand-600) aria-pressed:bg-(--color-brand-600) aria-pressed:text-white">
                                    {{ $g['name'] }} <span class="tabular opacity-70">{{ $g['count'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
        </section>

        {{-- ৪) তালিকা — নিজে স্ক্রল করে, তাই উপরের ছাপার সারি জায়গা ছাড়ে না --}}
        <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--color-border) px-4 py-2">
                <h2 class="font-semibold">{{ __('inventory::label.which_products') }}</h2>
                <span class="text-xs text-(--color-ink-muted)">{{ $tab === 'stock' ? __('inventory::label.stock_hint') : __('inventory::label.copies_hint') }}</span>
            </div>

            <div class="max-h-[calc(100vh-30rem)] min-h-64 overflow-y-auto" data-label-list>
                @foreach ($products as $product)
                    @php
                        [, $brandName] = LabelController::groupOf($product, 'brand');
                        [, $categoryName] = LabelController::groupOf($product, 'category');
                        $price = bccomp((string) ($product->sale_price ?? '0'), '0', 4) > 0 ? Money::format((string) $product->sale_price) : '';
                    @endphp
                    <label class="flex min-h-(--spacing-touch) items-center gap-3 border-b border-(--color-border) px-4 py-2 text-sm last:border-b-0 hover:bg-(--color-surface-hover)"
                           data-label-row data-find="{{ mb_strtolower(implode(' · ', array_filter([$product->name(), $product->name_en, $product->code, $product->barcode, $brandName, $categoryName]))) }}"
                           data-category="{{ LabelController::groupOf($product, 'category')[0] }}" data-brand="{{ LabelController::groupOf($product, 'brand')[0] }}"
                           data-name="{{ $product->name() }}" data-code="{{ $product->barcode ?: $product->code }}" data-price="{{ $price }}">
                        <input type="checkbox" name="products[]" value="{{ $product->id }}" class="size-4" @checked($tab === 'stock') @change="refresh">

                        <span class="w-32 shrink-0 font-medium">{{ $product->code }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ $product->name() }}</span>
                        <span class="hidden w-32 shrink-0 truncate text-xs text-(--color-ink-muted) xl:block">{{ $brandName }}</span>

                        {{-- গায়ে ছাপা নম্বরটা দেখানো হয়, কারণ ওটা থাকলে দাগে ওটাই বসে — কোডটা নয়। --}}
                        <span class="w-40 shrink-0 text-end text-xs text-(--color-ink-muted)">
                            {{ $product->barcode ?: __('inventory::label.own_code') }}
                        </span>

                        <span class="w-20 shrink-0 text-end text-xs text-(--color-ink-muted)">{{ __('inventory::label.in_stock') }} {{ $onHand[$product->id] ?? 0 }}</span>
                        <input type="number" name="qty[{{ $product->id }}]" value="{{ $onHand[$product->id] ?? 0 }}" min="0" max="1000" data-label-qty @input="refresh"
                               aria-label="{{ __('inventory::label.copies') }}"
                               class="w-20 shrink-0 rounded-md border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-end text-sm tabular disabled:opacity-40">
                    </label>
                @endforeach
                <p class="px-4 py-6 text-center text-sm text-(--color-ink-muted)" data-label-none hidden>{{ __('inventory::label.no_match') }}</p>
            </div>
        </section>

        {{-- ফোনে ছাপার বোতাম নিচে সাঁটা — বড় পর্দায় উপরের সারিতেই আছে --}}
        <div x-show="chosen > 0" x-cloak
             class="fixed inset-x-0 bottom-(--spacing-bottom-nav) z-40 border-t border-(--color-border) bg-(--color-surface-card) px-4 py-3 shadow-lg md:bottom-0 xl:hidden">
            <div class="mx-auto flex max-w-screen-2xl flex-wrap items-center gap-3">
                <span class="text-sm font-semibold tabular" x-text="summary"></span>
                <span class="flex-1"></span>
                <x-ui.button type="submit" tone="primary" icon="printer">{{ __('core.print.print') }}</x-ui.button>
            </div>
        </div>
    </form>
</x-layouts.app>
