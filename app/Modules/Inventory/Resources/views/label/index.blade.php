{{--
    লেবেল ছাপা — কোন পণ্যের, কয়টা করে।

    ── এক পর্দায় সব (মালিক, MRG, ২০ ডিসেম্বর ২০২৬) ─────────────────────
    উপরে দুই সারি মাত্র (মালিক, MRG, ২০ ডিসেম্বর ২০২৬, শেষ রূপ): ১) ছাপার নিয়ন্ত্রণ (কাগজ · কয় কপি — কেবল বারকোডে ·
    লেবেলে কী · ছোট নমুনা · ছাপুন); ২) ফিল্টার বার (কী ছাপবেন ▾ — স্টকের বারকোড/সব পণ্যের বারকোড/স্টকের IMEI/স্টকের
    সিরিয়াল · খোঁজা · বাছাই ▾ · শ্রেণি ▾ · ব্র্যান্ড ▾ · কয়টা বাছা)। IMEI/সিরিয়ালে এক পিস এক স্টিকার, দাগে পিসের নম্বর। বাকি পুরো উচ্চতা নিজে-স্ক্রল-করা তালিকার — ১৯২০×১০৮০-এ ছাপার বোতাম সবসময় চোখে থাকে। ⓘ খুঁজলে সারি লুকায়, বাছাই হারায় না: বাছা আর কয়টা ফর্মের নিজের ঘরে
    ([[label-picker.js]])। ⛔ ছাপার নকশা ([[print.labels]]) মালিকের "done" — এখানে কেবল পাতার নিয়ন্ত্রণ।
--}}
@php
    use App\Modules\Inventory\Http\Controllers\LabelController;
    use App\Core\Support\Money;

    $pieceTab = in_array($tab, LabelController::PIECE_TABS, true);
    $headTag = \App\Core\Support\PageHeading::tag();
    // ⓘ "কী ছাপবেন"-এর চার বিকল্প — ঠিকানার `tab` ধরে (ফিল্টার বারের শুরুতে)
    $kinds = ['stock' => __('inventory::label.kind_stock'), 'all' => __('inventory::label.kind_all'), 'imei' => __('inventory::label.kind_imei'), 'serial' => __('inventory::label.kind_serial')];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::label.title') }}</x-slot:title>


    <form method="POST" action="{{ route('inventory.label.print.post') }}" target="_blank"
          x-data="labelPicker" data-mode="{{ $pieceTab ? 'piece' : ($tab === 'stock' ? 'stock' : 'fixed') }}" data-price="{{ $defaultPrice ? '1' : '0' }}"
          data-summary="{{ __('inventory::label.summary') }}" class="space-y-2" data-label-picker @submit="pack">
        @csrf
        {{-- ⛔ বাছাই এক ঘরে যায় ([[LabelController::unpack()]]): সার্ভার এক অনুরোধে ১,০০০ ঘর নেয় (max_input_vars), প্রতি সারিতে দুই ঘর —
             ~৫০০ পণ্যের পরের লেবেল চুপচাপ বাদ পড়ত (CO, ২০ ডিসেম্বর ২০২৬) --}}
        <input type="hidden" name="pack" value="" data-label-pack>
        <input type="hidden" name="fields" value="1">
        @if ($pieceTab)
            <input type="hidden" name="piece_tab" value="{{ $tab }}">
        @endif

        {{--
            ⭐ মাথা দুই সারি (মালিক, MRG, ২০ ডিসেম্বর ২০২৬): বাঁ কলামে সারি ১ = শিরোনাম ⓘ · কাগজ · কোডের ধরন · কয় কপি (বারকোডে) · লেবেলে কী,
              সারি ২ = ফিল্টার বার; ডান কলামে নমুনা আর ছাপুন — দুই সারি জুড়ে খাড়া, মাঝে ফাঁকা নেই। সরু পর্দায় সারি ১ ভাঁজ হয়।
        --}}
        <div class="grid grid-cols-1 items-center gap-x-4 gap-y-2 lg:grid-cols-[minmax(0,1fr)_auto]" data-label-head>
        <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2" data-label-print-row>
            {{-- ⭐ পাতার নিজের মাথা (মালিক, MRG, ২০ ডিসেম্বর ২০২৬: তিন সারি থেকে দুই) — শিরোনাম আর তার ডানে ছাপার নিয়ন্ত্রণ এক লাইনে;
                 নিয়ন্ত্রণগুলো ফর্মের ভেতরে থাকতে হয় (একই Alpine, একই জমা), তাই শেলের page-header নয়। ⓘ ট্যাগ [[PageHeading::tag()]] থেকে
                 (পাতায় একটাই h1), রং `data-page-title`-এ; ব্যাখ্যা ⓘ-এর title-এ --}}
            <{{ $headTag }} data-page-title class="flex shrink-0 items-center gap-1 text-xl font-semibold">{{ __('inventory::label.title') }}<span class="text-(--color-ink-muted)" role="img" title="{{ __('inventory::label.subtitle') }}" aria-label="{{ __('inventory::label.subtitle') }}"><x-ui.icon name="info" :size="15" /></span></{{ $headTag }}>


            <label class="flex shrink-0 items-center gap-1.5 text-sm">
                <span class="text-(--color-ink-muted)">{{ __('inventory::label.paper') }}</span>
                <select name="paper" @change="paperChanged" data-label-paper
                        class="h-(--spacing-touch) lg:h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                    @foreach ($papers as $value => $name)
                        <option value="{{ $value }}" @selected($value === $defaultPaper)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>

            {{-- ⭐ কোডের ধরন — বারকোড বা QR (মালিক, ২০ ডিসেম্বর ২০২৬); ডিফল্ট কোম্পানির সেটিং `pos.label.code`, এখানে বদলালে কেবল এই ছাপায় --}}
            <label class="flex shrink-0 items-center gap-1.5 text-sm">
                <span class="text-(--color-ink-muted)">{{ __('inventory::label.code_kind') }}</span>
                <select name="code" @change="codeChanged" data-label-code
                        class="h-(--spacing-touch) lg:h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                    @foreach (LabelController::CODE_KINDS as $value)
                        <option value="{{ $value }}" @selected($value === $codeKind)>{{ __('inventory::label.code_'.$value) }}</option>
                    @endforeach
                </select>
            </label>

            @unless ($pieceTab)
            <fieldset class="flex shrink-0 items-center gap-2 text-sm" data-label-copies>
                <legend class="sr-only">{{ __('inventory::label.copies_mode') }}</legend>
                {{-- ⓘ ছোট রূপ — "কপি: (মজুদের সমান / [n])" (মালিক, MRG, ২০ ডিসেম্বর ২০২৬: মাথা দুই সারিতে আঁটাতে); পুরো কথা legend আর title-এ --}}
                <span class="text-(--color-ink-muted)" aria-hidden="true" title="{{ __('inventory::label.copies_mode') }}">{{ __('inventory::label.copies_short') }}:</span>
                <label class="flex items-center gap-1"><input type="radio" value="stock" x-model="mode" @change="modeChanged" class="size-4"> {{ __('inventory::label.copies_stock') }}</label>
                <span class="text-(--color-ink-muted)" aria-hidden="true">/</span>
                <label class="flex items-center gap-1" title="{{ __('inventory::label.copies_fixed') }}"><input type="radio" value="fixed" x-model="mode" @change="modeChanged" class="size-4" aria-label="{{ __('inventory::label.copies_fixed') }}"></label>
                <input type="number" name="copies" min="1" max="200" value="1" x-model="copies" @input="refresh"
                       aria-label="{{ __('inventory::label.copies') }}" title="{{ __('inventory::label.copies_hint') }}"
                       class="h-(--spacing-touch) lg:h-(--spacing-field-compact) w-14 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-end tabular">
            </fieldset>
            @endunless

            {{-- ⭐ লেবেলে কী — ছোট মেনু "লেবেলে: n ▾" (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; শ্রেণি/ব্র্যান্ডের মেনুর ছাঁচ); ⓘ বন্ধ মেনুর টিকও ফর্মে যায় --}}
            <details class="relative shrink-0 text-sm" data-label-fields data-count="{{ __('inventory::label.on_label_count') }}" @click.outside="closeMenu" @keydown.escape="closeMenu">
                <summary class="flex h-(--spacing-touch) lg:h-(--spacing-field-compact) cursor-pointer list-none items-center gap-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 hover:bg-(--color-surface-hover)"
                         title="{{ __('inventory::label.on_label') }}">
                    <span x-text="fieldsSummary">{{ __('inventory::label.on_label') }}</span> <span aria-hidden="true">▾</span>
                </summary>
                <fieldset class="absolute start-0 top-full z-30 mt-1 flex w-56 flex-col gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 shadow-lg">
                    <legend class="sr-only">{{ __('inventory::label.on_label') }}</legend>
                    <label class="flex items-center gap-2"><input type="checkbox" name="show_shop" value="1" x-model="showShop" checked class="size-4"> {{ __('inventory::label.f_shop') }}</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="show_name" value="1" x-model="showName" checked class="size-4"> {{ __('inventory::label.f_name') }}</label>
                    {{-- ⭐ রং — নামের পরে; বন্ধ করলে স্টিকারে রং ছাপা হয় না (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
                    <label class="flex items-center gap-2"><input type="checkbox" name="show_colour" value="1" x-model="showColour" checked class="size-4"> {{ __('inventory::label.f_colour') }}</label>
                    <label class="flex items-center gap-2" title="{{ __('inventory::label.price_note') }}"><input type="checkbox" name="price" value="1" x-model="showPrice" @checked($defaultPrice) class="size-4"> {{ __('inventory::label.f_price') }}</label>
                    <label class="flex items-center gap-2 text-(--color-ink-muted)" title="{{ __('inventory::label.barcode_always') }}"><input type="checkbox" checked disabled class="size-4"> {{ __('inventory::label.f_barcode') }}</label>
                </fieldset>
            </details>

            {{-- ডান কোণে: ছোট নমুনা (প্রথম বাছা পণ্য দিয়ে; আসল মাপ-নকশা ছাপায় — [[print.labels]]) আর ছাপুন --}}
        </div>

            <div class="hidden shrink-0 items-center gap-3 self-stretch border-s border-(--color-border) ps-3 lg:row-span-2 lg:flex" data-label-go>
                <figure class="shrink-0" data-label-preview title="{{ __('inventory::label.preview') }}">
                    <figcaption class="sr-only">{{ __('inventory::label.preview') }}</figcaption>
                    <div x-show="barcodeSticker" class="flex aspect-[38/25] w-28 flex-col items-center justify-center overflow-hidden rounded-sm border border-(--color-border) bg-white px-0.5 text-center leading-none text-black">
                        <span x-show="showShop" class="w-full truncate text-[7px] font-bold uppercase">{{ \Illuminate\Support\Str::limit($shop, 28, '') }}</span>
                        <span x-show="showName" x-text="sampleName" class="w-full truncate text-[8px] font-bold"></span>
                        <span class="my-0.5 h-3.5 w-4/5 bg-[repeating-linear-gradient(90deg,currentColor_0_1px,transparent_1px_2px)]" aria-hidden="true"></span>
                        <span x-text="sampleCode" class="text-[7px] font-bold"></span>
                        <span x-show="showPrice" x-text="samplePrice" class="text-[8px] font-bold"></span>
                    </div>
                    {{-- QR-এর নমুনা — বাঁয়ে বর্গ, ডানে লেখা (ছাপার একই সাজ) --}}
                    <div x-show="qrSticker" class="flex aspect-[38/25] w-28 items-center gap-1 overflow-hidden rounded-sm border border-(--color-border) bg-white px-0.5 leading-none text-black" data-label-preview-qr>
                        <span class="aspect-square w-[42%] shrink-0 bg-[repeating-conic-gradient(currentColor_0_25%,transparent_0_50%)] bg-[length:4px_4px] ring-1 ring-current" aria-hidden="true"></span>
                        <span class="flex min-w-0 flex-1 flex-col gap-px">
                            <span x-show="showShop" class="truncate text-[6px] font-bold uppercase">{{ \Illuminate\Support\Str::limit($shop, 16, '') }}</span>
                            <span x-show="showName" x-text="sampleName" class="truncate text-[7px] font-bold"></span>
                            <span x-show="showPrice" x-text="samplePrice" class="text-[7px] font-bold"></span>
                            <span x-text="sampleCode" class="truncate text-[6px] font-bold"></span>
                        </span>
                    </div>
                    <div x-show="sheet" class="grid w-28 grid-cols-3 gap-0.5 rounded-sm border border-(--color-border) bg-white p-0.5" title="{{ __('inventory::label.preview_sheet') }}">
                        @for ($i = 0; $i < 6; $i++)
                            <span class="h-5 rounded-[1px] border border-dashed border-(--color-border)"></span>
                        @endfor
                    </div>
                </figure>
                <x-ui.button type="submit" tone="primary" icon="printer" ::disabled="nothing" title="{{ __('inventory::label.opens_in_new_tab') }}">{{ __('core.print.print') }}</x-ui.button>
            </div>


        {{--
            ⭐ সারি ২ — ফিল্টার বার, অন্য তালিকার ছাঁকনির বারের ধাঁচে ([[x-ui.filter-bar]]-এর একই জমিন ও কিনারা), এক লাইনে:
              খোঁজা · সব বাছুন · সব বাদ · শুধু বাছাগুলো · শ্রেণি ▾ · ব্র্যান্ড ▾ · "N টা পণ্য, M টা লেবেল বাছা"।
              ⓘ চিপগুলো ছোট মেনুতে ভাঁজ (<details> — JS ছাড়াই খোলে-বন্ধ হয়, কিবোর্ডে Enter/Space), তাই কখনো দুই লাইনে ভাঙে না;
              চিপ চাপা কি না (aria-pressed) [[label-picker.js]] আগের মতোই বসায়।
        --}}
        <div class="flex items-center gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-toolbar) px-2 py-1.5 text-sm max-xl:flex-wrap" data-label-select-row>
            {{-- ⭐ কী ছাপবেন — আগের ট্যাবের জায়গায় (মালিক, MRG, ২০ ডিসেম্বর ২০২৬, শেষ রূপ): স্টকের বারকোড · সব পণ্যের বারকোড · স্টকের IMEI ·
                 স্টকের সিরিয়াল। ⓘ প্রতিটা একটা লিংক — ঠিকানা আগের মতোই `?tab=` (পুরনো লিংক ভাঙে না), JS লাগে না --}}
            <details class="relative shrink-0" data-label-kind-menu @click.outside="closeMenu" @keydown.escape="closeMenu">
                <summary class="flex h-(--spacing-touch) lg:h-(--spacing-field-compact) cursor-pointer list-none items-center gap-1 rounded-(--radius-field) border border-(--color-brand-600) bg-(--color-surface-card) px-3 font-medium hover:bg-(--color-surface-hover)"
                         aria-label="{{ __('inventory::label.what_to_print') }}: {{ $kinds[$tab] }}" title="{{ __('inventory::label.what_to_print') }}">
                    {{ $kinds[$tab] }} <span aria-hidden="true">▾</span>
                </summary>
                {{-- ⛔ <nav> নয় — শেলের [[abos-list-head.js]] মাথার নিচের প্রথম `nav`-কে (≥২ লিংক, একটা aria-current) পাতার ট্যাব ধরে শিরোনামের
                     পাশে আরেকবার বসাত (mgo, ২০ ডিসেম্বর ২০২৬: "কী ছাপবেন" দুই জায়গায়) --}}
                <div role="group" class="absolute start-0 top-full z-30 mt-1 flex w-56 flex-col rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) py-1 shadow-lg"
                     aria-label="{{ __('inventory::label.what_to_print') }}" data-label-kinds>
                    @foreach ($kinds as $key => $name)
                        <a href="{{ route('inventory.label.index', array_filter(['tab' => $key === 'stock' ? null : $key, 'code' => request()->query('code')])) }}" data-label-kind="{{ $key }}"
                           @if ($tab === $key) aria-current="page" @endif
                           class="px-3 py-1.5 hover:bg-(--color-surface-hover) aria-[current=page]:font-semibold aria-[current=page]:text-(--color-brand-600)">{{ $name }}</a>
                    @endforeach
                </div>
            </details>
            <label class="min-w-48 flex-1 xl:max-w-md" for="label-search">
                <span class="sr-only">{{ __('inventory::label.search') }}</span>
                <input id="label-search" type="search" x-model="q" @input="refresh" autocomplete="off" data-label-search
                       placeholder="{{ __('inventory::label.search_placeholder') }}"
                       class="h-(--spacing-touch) lg:h-(--spacing-field-compact) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm">
            </label>
            {{-- বাছাই ▾ — সব বাদ · সব বাছুন · শুধু বাছাগুলো; ⭐ শুরুতে কিছুই বাছা নয় (মালিক, ২০ ডিসেম্বর ২০২৬), শ্রেণি/ব্র্যান্ডের মেনুর একই ছাঁচে (মালিক, শেষ রূপ) --}}
            <details class="relative shrink-0" data-label-select-menu @click.outside="closeMenu" @keydown.escape="closeMenu">
                <summary class="flex h-(--spacing-touch) lg:h-(--spacing-field-compact) cursor-pointer list-none items-center gap-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 hover:bg-(--color-surface-hover)">
                    {{ __('inventory::label.selection') }} <span aria-hidden="true">▾</span>
                </summary>
                <div class="absolute start-0 top-full z-30 mt-1 flex w-56 flex-col items-stretch gap-1 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-2 shadow-lg">
                    <x-ui.button type="button" tone="ghost" @click="selectNone" data-label-none-btn>{{ __('inventory::label.select_none') }}</x-ui.button>
                    <x-ui.button type="button" tone="ghost" @click="selectAll" data-label-all>{{ __('inventory::label.select_all') }}</x-ui.button>
                    <x-ui.button type="button" tone="ghost" @click="toggleOnly" ::aria-pressed="onlyChosen" data-label-only>{{ __('inventory::label.only_chosen') }}</x-ui.button>
                </div>
            </details>
            @foreach (['category' => [$categories, __('inventory::label.by_category')], 'brand' => [$brands, __('inventory::label.by_brand')]] as $kind => [$groups, $title])
                @if ($groups !== [])
                    <details class="relative shrink-0" data-label-group-menu="{{ $kind }}" @click.outside="closeMenu" @keydown.escape="closeMenu">
                        <summary class="flex h-(--spacing-touch) lg:h-(--spacing-field-compact) cursor-pointer list-none items-center gap-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 hover:bg-(--color-surface-hover)"
                                 title="{{ __('inventory::label.group_hint') }}">
                            {{ $title }} <span class="tabular text-xs text-(--color-ink-muted)">{{ count($groups) }}</span>
                            <span aria-hidden="true">▾</span>
                        </summary>
                        <div class="absolute start-0 top-full z-30 mt-1 flex max-h-72 w-80 flex-wrap content-start gap-1.5 overflow-y-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-2 shadow-lg"
                             data-label-groups="{{ $kind }}">
                            {{-- ⭐ মেনুর ভেতরে খোঁজা — লিখলেই নামগুলো ছেঁকে আসে (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
                            <input type="search" autocomplete="off" @input="filterGroups" @keydown.enter.prevent="filterGroups" data-label-group-search data-kind="{{ $kind }}"
                                   placeholder="{{ __('inventory::label.group_search') }}" aria-label="{{ __('inventory::label.group_search') }}"
                                   class="mb-1 h-(--spacing-field) w-full basis-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm">
                            @foreach ($groups as $key => $g)
                                <button type="button" @click="toggleGroup" data-label-group data-kind="{{ $kind }}" data-value="{{ $key }}" data-find="{{ mb_strtolower((string) $g['name']) }}" aria-pressed="false"
                                        class="shrink-0 rounded-full border border-(--color-border) px-3 py-1 text-xs aria-pressed:border-(--color-brand-600) aria-pressed:bg-(--color-brand-600) aria-pressed:text-white">
                                    {{ $g['name'] }} <span class="tabular opacity-70">{{ $g['count'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </details>
                @endif
            @endforeach
            <span class="ms-auto shrink-0 font-semibold tabular" x-text="summary" data-label-summary></span>
        </div>
        </div>

        {{-- ৪) তালিকা — নিজে স্ক্রল করে, তাই উপরের ছাপার সারি জায়গা ছাড়ে না --}}
        <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--color-border) px-4 py-1.5">
                <h2 class="font-semibold">{{ __('inventory::label.which_products') }}</h2>
                <span class="text-xs text-(--color-ink-muted)">{{ $pieceTab ? __('inventory::label.piece_hint') : ($tab === 'stock' ? __('inventory::label.stock_hint') : __('inventory::label.copies_hint')) }}</span>
            </div>

            <div class="max-h-[calc(100dvh-18rem)] min-h-64 overflow-y-auto" data-label-list>
                @if ($pieceTab)
                {{-- ⭐ এক পিস এক সারি: কোড · নাম (আর রং) · নম্বর · গুদাম · ব্র্যান্ড; খোঁজা পিসের নম্বরেও (বাক্সের বাড়তি নম্বরসহ) --}}
                @forelse ($pieces as $row)
                    @php
                        $product = $row['product'];
                        $piece = $row['piece'];
                        [, $brandName] = LabelController::groupOf($product, 'brand');
                        [, $categoryName] = LabelController::groupOf($product, 'category');
                        $piecePrice = (string) ($piece->sale_price ?? '') !== '' && bccomp((string) $piece->sale_price, '0', 4) > 0 ? (string) $piece->sale_price : (string) ($product->sale_price ?? '0');
                        $price = bccomp($piecePrice, '0', 4) > 0 ? Money::tag($piecePrice) : '';
                        $place = $piece->warehouse ? (app()->getLocale() === 'bn' && filled($piece->warehouse->name_bn) ? $piece->warehouse->name_bn : $piece->warehouse->name_en) : '';
                        $colour = trim((string) $piece->color);
                    @endphp
                    <label class="flex min-h-(--spacing-touch) items-center gap-3 border-b border-(--color-border) px-4 py-2 text-sm last:border-b-0 hover:bg-(--color-surface-hover)"
                           data-label-row data-label-piece data-find="{{ mb_strtolower(implode(' · ', array_filter([$row['number'], $piece->serial_no, ...$piece->identifiers->pluck('value')->all(), $product->name(), $product->name_en, $product->code, $brandName, $categoryName, $colour, $place]))) }}"
                           data-category="{{ LabelController::groupOf($product, 'category')[0] }}" data-brand="{{ LabelController::groupOf($product, 'brand')[0] }}"
                           data-name="{{ $colour !== '' ? $product->name().' '.$colour : $product->name() }}" data-code="{{ $row['number'] }}" data-price="{{ $price }}">
                        <input type="checkbox" name="pieces[]" value="{{ $piece->id }}" class="size-4" @change="refresh" data-label-box>

                        <span class="w-20 shrink-0 truncate font-medium sm:w-32">{{ $product->code }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ $product->name() }}@if ($colour !== '') <span class="text-(--color-ink-muted)">· {{ $colour }}</span>@endif</span>
                        <span class="w-32 shrink-0 truncate font-mono text-xs tabular sm:w-44" title="{{ __('inventory::label.piece_number') }}">{{ $row['number'] }}</span>
                        <span class="hidden w-32 shrink-0 truncate text-xs text-(--color-ink-muted) lg:block" title="{{ __('inventory::label.piece_place') }}">{{ $place }}</span>
                        <span class="hidden w-32 shrink-0 truncate text-xs text-(--color-ink-muted) xl:block">{{ $brandName }}</span>
                    </label>
                @empty
                    <p class="px-4 py-6 text-center text-sm text-(--color-ink-muted)">{{ __('inventory::label.no_pieces') }}</p>
                @endforelse
                @else
                @foreach ($products as $product)
                    @php
                        [, $brandName] = LabelController::groupOf($product, 'brand');
                        [, $categoryName] = LabelController::groupOf($product, 'category');
                        $price = bccomp((string) ($product->sale_price ?? '0'), '0', 4) > 0 ? Money::tag((string) $product->sale_price) : '';
                    @endphp
                    <label class="flex min-h-(--spacing-touch) items-center gap-3 border-b border-(--color-border) px-4 py-2 text-sm last:border-b-0 hover:bg-(--color-surface-hover)"
                           data-label-row data-find="{{ mb_strtolower(implode(' · ', array_filter([$product->name(), $product->name_en, $product->code, $product->barcode, $brandName, $categoryName]))) }}"
                           data-category="{{ LabelController::groupOf($product, 'category')[0] }}" data-brand="{{ LabelController::groupOf($product, 'brand')[0] }}"
                           data-name="{{ $product->name() }}" data-code="{{ $product->barcode ?: $product->code }}" data-price="{{ $price }}">
                        <input type="checkbox" name="products[]" value="{{ $product->id }}" class="size-4" @change="refresh" data-label-box>

                        <span class="w-20 shrink-0 truncate font-medium sm:w-32">{{ $product->code }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ $product->name() }}</span>
                        <span class="hidden w-32 shrink-0 truncate text-xs text-(--color-ink-muted) xl:block">{{ $brandName }}</span>

                        {{-- গায়ে ছাপা নম্বরটা দেখানো হয়, কারণ ওটা থাকলে দাগে ওটাই বসে — কোডটা নয়। --}}
                        <span class="hidden w-40 shrink-0 text-end text-xs text-(--color-ink-muted) lg:block">
                            {{ $product->barcode ?: __('inventory::label.own_code') }}
                        </span>

                        <span class="hidden w-20 shrink-0 text-end text-xs text-(--color-ink-muted) sm:block">{{ __('inventory::label.in_stock') }} {{ $onHand[$product->id] ?? 0 }}</span>
                        <input type="number" name="qty[{{ $product->id }}]" value="{{ $onHand[$product->id] ?? 0 }}" min="0" max="5000" data-label-qty @input="refresh"
                               aria-label="{{ __('inventory::label.copies') }}"
                               class="w-16 shrink-0 rounded-md border border-(--color-border) bg-(--color-surface-card) px-2 py-2.5 text-end sm:w-20 lg:py-1 text-sm tabular disabled:opacity-40">
                    </label>
                @endforeach
                @endif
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
