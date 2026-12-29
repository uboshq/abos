{{--
    খোলা মজুদ — পুরনো খাতা থেকে আসার দিনের একবারের কাজ।

    ── কেন ফর্মের পাশে বসানো তালিকাটা ─────────────────────────────────
    খোলা মজুদ বসানো হয় একদিনে নয়, কয়েকদিন ধরে — পণ্য ধরে ধরে, গুদাম ধরে
    ধরে। মাঝপথে "কোনটা করা হয়ে গেছে" প্রশ্নটা বারবার আসে, আর উত্তরটা
    হাতের কাছে না থাকলে একই পণ্য দুইবার বসানোর চেষ্টা হয়।

    সার্ভার সেটা আটকায় ঠিকই, কিন্তু আটকানো আর জানানো এক জিনিস নয়।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::menu.opening') }}</x-slot:title>

    {{-- ⭐ দর লুকানো থাকলে মূল্যও — অডিট ম১২, ৫ অক্টোবর ২০২৬। ⛔ আগে দর ঢাকা অথচ মূল্য খোলা: মূল্য ÷ পরিমাণ = দর, পাহারাটা অলংকার। --}}
    @php $showCost = \App\Core\Security\FieldSecurity::visible(\App\Modules\Inventory\Models\StockMovement::class, 'unit_cost'); @endphp
    {{-- ⓘ লিঙ্কটা এখানে, কলামের তালিকায় নয় — `:columns="…"`-এর ভেতরে `"` বসলে অ্যাট্রিবিউটটাই কেটে যায় আর পুরো টেবিল কাঁচা লেখা হয়ে ছাপে --}}
    @php
        $editLink = fn ($r) => new \Illuminate\Support\HtmlString(
            '<a data-opening-edit href="'.e(route('inventory.stock.opening.edit', $r->id)).'" class="text-(--color-brand-600) hover:underline">'.e(__('core.action.edit')).'</a>'
        );
    @endphp

    @php
        $columns = [
                ['key' => 'trx_date', 'label' => __('inventory::field.date'), 'width' => '7rem',
                 'render' => fn ($r) => \App\Core\Support\DateFormat::format($r->trx_date)],
                ['key' => 'product', 'label' => __('inventory::field.product'),
                 // ⭐ একই পণ্য × গুদাম × লটে একাধিক খোলা মজুদ — লাল "দুইবার" (মালিক, ২৩ ডিসেম্বর ২০২৬)
                 'render' => fn ($r) => new \Illuminate\Support\HtmlString(e($r->product_code . ' - '
                     . (app()->getLocale() === 'bn' && $r->name_bn ? $r->name_bn : $r->name_en))
                     . ((int) ($r->openings ?? 1) > 1
                         ? ' <span data-opening-twice title="'.e(__('inventory::message.opening_twice_hint')).'" class="ms-1 rounded-full bg-(--color-badge-danger-bg) px-2 py-0.5 text-2xs font-semibold text-(--color-badge-danger-ink)">'.e(__('inventory::message.opening_twice_mark')).'</span>'
                         : ''))],
                ['key' => 'warehouse', 'label' => __('inventory::field.warehouse'), 'width' => '10rem',
                 'render' => fn ($r) => app()->getLocale() === 'bn' && $r->warehouse_bn
                     ? $r->warehouse_bn : $r->warehouse_en],
                ['key' => 'qty', 'label' => __('inventory::field.quantity'), 'numeric' => true, 'width' => '7rem',
                 'render' => fn ($r) => \App\Core\Support\Money::quantity($r->qty)],
                /*
                 * খোলা মজুদের দর — অন্য নামে ক্রয়মূল্য।
                 *
                 * পণ্যের পাতায় ক্রয়মূল্য ঢেকে এখানে খোলা রাখলে
                 * পাহারাটা অলংকার হত: এক পর্দায় বন্ধ, অন্যটায়
                 * একই সংখ্যা।
                 */
                ['key' => 'unit_cost', 'label' => __('inventory::field.opening_rate'),
                 'numeric' => true, 'width' => '8rem',
                 'render' => fn ($r) => $showCost
                     ? \App\Core\Support\Money::format($r->unit_cost)
                     : \App\Core\Security\FieldSecurity::mask()],
                ['key' => 'value', 'label' => __('inventory::field.opening_value'),
                 'numeric' => true, 'width' => '9rem',
                 'render' => fn ($r) => $showCost
                     ? \App\Core\Support\Money::format($r->value)
                     : \App\Core\Security\FieldSecurity::mask()],
                /* ⭐ সংশোধন — মালিক, ৬ অক্টোবর ২০২৬ ([[OpeningCorrectionController]]); শর্ত না মিললে সেই পাতাই বলে কেন */
                ['key' => 'edit', 'label' => '', 'width' => '6rem', 'render' => $editLink],
            ];

        // ⭐ ছাঁকনির বার সব রূপে, পাতার একেবারে উপরে নামের সাথে এক লাইনে (মালিক, ১৬ ডিসেম্বর ২০২৬: "ফিল্টার বারটা ম্যান্ডেটরি")
        $facetPanel = \App\Core\ListFilter\Facets::panel([
            \App\Core\ListFilter\Facets::dates(__('core.list_filter.date')),
            \App\Core\ListFilter\Facets::pick('warehouse', __('inventory::field.warehouse'), $warehouses->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all()),
        ]);
    @endphp

    {{-- ⭐ দুই লিংক ব্রেডক্রাম্বের একদম ডানে (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @push('crumb-end')
        <a href="{{ route('inventory.stock.opening.principal') }}" class="whitespace-nowrap text-(--color-brand-600) hover:underline" data-opening-principal-link>{{ __('inventory::message.opening_principal_link') }}</a>
        {{-- ⭐ ধরনটা আগে থেকে বাছা, পাশে নমুনা ফাইল (MRG, ২১ ডিসেম্বর ২০২৬) --}}
        @can('system_admin.import.manage')
            <a href="{{ route('system_admin.import.index', ['kind' => 'opening_stock']) }}" class="whitespace-nowrap text-(--color-brand-600) hover:underline" data-opening-import>{{ __('core.import.from_excel') }}</a>
            <a href="{{ route('system_admin.import.template', ['kind' => 'opening_stock']) }}" class="whitespace-nowrap text-(--color-brand-600) hover:underline" data-opening-template>↓ {{ __('core.import.template') }}</a>
        @endcan
    @endpush
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-opening-bar class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :count="trans_choice('core.count.records', $entered->total(), ['count' => $entered->total()])"
                          :search-placeholder="__('inventory::field.product')" :columns="$columns"
                          :sort="['recent' => __('inventory::sort.recent'), 'oldest' => __('inventory::sort.oldest'), 'name' => __('inventory::sort.name')]"
                          :quiet="['rows']" :facets="$facetPanel">
                <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('inventory::menu.opening') }}</h1></x-slot:start>
            </x-ui.toolbar>
        </form>
    </div>



    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                    text-(--color-badge-danger-ink)">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="space-y-4">

        {{--
            ⭐ খোলা মজুদের কার্ট — মালিক, ৬ অক্টোবর ২০২৬: *"এভাবে না দিয়ে পাশাপাশি করে দিলে হতো না"*।
            ⓘ উপরে একবার গুদাম, তারিখ, বিবরণ; নিচে প্রতি সারি এক পণ্য। এক চাপে সব সারি, এক লেনদেনে
            ([[OpeningStockController::storeMany()]]); একটা সারি ভুল হলে কোনোটাই বসে না, আর ভুল সারিটা লাল।
            ⭐ দ্বিতীয় ধাপ, একই দিন — মালিক: সার্চ বার (কোড, নাম, বারকোড), পরিমাণের পাশে ফ্রি, দর-মার্কআপ-মার্জিন-বিক্রয়মূল্য
            (যেকোনো একটা লিখলে বাকিগুলো), লট খালি = "Opening", Enter = পরের ঘর, সারির মূল্য আর মোট সাথে সাথে।
            ⓘ যুক্তিটা [[opening-cart.js]]-এ, এখানে কেবল নাম ডাকা (CSP-Alpine)।
        --}}
        @php
            $cartRows = max(15, min(200, (int) request('rows', 15)), count((array) old('rows', [])));
            $bad = collect($errors->keys())
                ->map(fn ($k) => preg_match('/^rows\.(\d+)\./', $k, $m) === 1 ? (int) $m[1] : null)
                ->filter(fn ($v) => $v !== null)->unique()->values()->all();
            $mainStore = $warehouses->firstWhere('is_default', true)?->id ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null);

            // ⓘ দর লুকানো থাকলে তালিকায় পণ্যের কেনা দর যায় না — লেখা যায়, দেখা যায় না (অডিট ম১২)
            $cartShowsCost = \App\Core\Security\FieldSecurity::visible(\App\Modules\Inventory\Models\StockMovement::class, 'unit_cost');
            $catalogue = $products->map(fn ($p) => [
                'id' => $p->id,
                'code' => (string) $p->code,
                'name' => (string) $p->name(),
                'barcode' => (string) ($p->barcode ?? ''),
                'find' => mb_strtolower($p->code.' '.$p->name_en.' '.$p->name_bn.' '.($p->barcode ?? '')),
                'rate' => $cartShowsCost && $p->purchase_price !== null ? (string) $p->purchase_price : '',
                'sales_price' => $p->sale_price !== null ? (string) $p->sale_price : '',
                'wholesale_price' => $p->wholesale_price !== null ? (string) $p->wholesale_price : '',
                'pricing_anchor' => (string) ($p->pricing_anchor ?? ''),
                'pricing_pct' => $p->pricing_pct !== null ? (string) $p->pricing_pct : null,
                // ⭐ নম্বর-ধরা পণ্য — সারির "IMEI / সিরিয়াল" বোতাম কেবল এতে পিস নেয়
                'serial' => (bool) $p->track_serial,
                // ⭐ নম্বরের ধরন — স্ক্যানের টিক এ থেকে আগে বাছা (IMEI-১/২ বা কেবল সিরিয়াল)
                'kind' => $p->usesSerialOnly() ? 'serial' : 'imei',
                // ⭐ গুদাম → আগে বসানো খোলা মজুদ — বাছার সাথে সাথে পপআপ (মালিক, ২৩ ডিসেম্বর ২০২৬)
                'opened' => (object) ($opened[$p->id] ?? []),
            ])->values()->all();
            $cartTexts = [
                'not_tracked' => __('inventory::message.opening_pieces_not_tracked'),
                'needs_number' => __('inventory::message.opening_pieces_needs_number'),
                'bad_imei' => __('inventory::validation.imei_invalid', ['no' => ':no']),
                'twice' => __('inventory::message.opening_scan_twice', ['no' => ':no']),
                'already' => __('inventory::message.opening_already_popup', ['product' => ':product', 'date' => ':date', 'qty' => ':qty']),
                'in_cart' => __('inventory::message.opening_already_in_cart', ['product' => ':product']),
            ];
            $seed = collect((array) old('rows', []))->map(fn ($r, $i) => array_merge((array) $r, [
                'error' => collect($errors->get("rows.$i.*"))->flatten()->implode(' '),
            ]))->all();
        @endphp
        <section data-boxed data-opening-cart class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="sr-only">{{ __('inventory::message.opening_cart_title') }}</h2>

            @if ($bad !== [])
                <p role="alert" class="mb-3 text-sm font-medium text-(--color-badge-danger-ink)">{{ __('inventory::message.opening_cart_row_error') }}</p>
            @endif

            <form method="POST" action="{{ route('inventory.stock.opening.cart') }}"
                  x-data="openingCart({ products: @js($catalogue), rows: @js((object) $seed), count: @js($cartRows), texts: @js($cartTexts) })">
                @csrf

                <div class="mb-3 grid gap-3 sm:grid-cols-3">
                    <x-ui.select name="warehouse_id" :label="__('inventory::field.warehouse')"
                                 :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->name()])"
                                 :selected="old('warehouse_id', $mainStore)"
                                 placeholder="-" required />
                    <x-ui.field name="trx_date" type="date" :label="__('inventory::field.date')"
                                :value="old('trx_date', now()->toDateString())" />
                    <x-ui.field name="narration" :label="__('inventory::field.narration')" :value="old('narration')" />
                </div>

                <div class="overflow-x-auto">
                    <table class="ui-list w-full text-sm">
                        <thead>
                            <tr class="border-b border-(--color-border) text-left text-(--color-ink-muted)">
                                <th class="w-8">#</th>
                                <th class="min-w-56">{{ __('inventory::field.product') }}</th>
                                <th class="w-28">{{ __('inventory::message.opening_pieces_col') }}</th>
                                <th class="w-20 text-right">{{ __('inventory::field.quantity') }}</th>
                                <th class="w-16 text-right">{{ __('inventory::field.free') }}</th>
                                <th class="w-24 text-right">{{ __('inventory::field.opening_rate') }}</th>
                                <th class="w-20 text-right">{{ __('inventory::field.markup') }} %</th>
                                <th class="w-20 text-right">{{ __('inventory::field.margin') }} %</th>
                                <th class="w-24 text-right">{{ __('inventory::field.sale_price') }}</th>
                                {{-- ⭐ the wholesale price with its own markup and margin (owner, 20 Dec 2026) --}}
                                <th class="w-24 text-right">{{ __('inventory::field.wholesale_price') }}</th>
                                <th class="w-20 text-right">{{ __('inventory::field.wholesale_markup') }} %</th>
                                <th class="w-20 text-right">{{ __('inventory::field.wholesale_margin') }} %</th>
                                <th class="w-24 text-right">{{ __('inventory::field.opening_value') }}</th>
                                <th class="w-28">{{ __('inventory::field.batch_no') }}</th>
                                <th class="w-32">{{ __('inventory::field.expiry_date') }}</th>
                                <th class="w-36">{{ __('inventory::field.opening_principal') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, i) in rows" :key="row.key">
                                <tr data-cart-row class="border-b border-(--color-border)/60" :class="row.error ? 'bg-(--color-badge-danger-bg)' : ''">
                                    <td class="num text-(--color-ink-muted)" x-text="i + 1"></td>
                                    <td class="relative">
                                        <input type="hidden" :name="name(i, 'product_id')" :value="row.product_id">
                                        <input :name="name(i, 'product')" x-model="row.search" data-cell="product" autocomplete="off"
                                               placeholder="{{ __('inventory::message.opening_cart_search') }}" aria-label="{{ __('inventory::field.product') }}"
                                               x-on:input="typed(row)" x-on:keydown.arrow-down.prevent="down(row)" x-on:keydown.arrow-up.prevent="up(row)"
                                               x-on:keydown.escape="close(row)" x-on:blur="close(row)" x-on:keydown.enter="enter($event, row)"
                                               class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                                        <ul x-show="row.open" x-cloak role="listbox" data-cart-matches
                                            class="absolute z-20 mt-1 max-h-64 w-80 overflow-y-auto rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) shadow-lg">
                                            <template x-for="(p, n) in matches(row)" :key="p.id">
                                                <li role="option" x-on:mousedown.prevent="pick(row, p)"
                                                    class="cursor-pointer px-2 py-1 hover:bg-(--color-surface-sunken)"
                                                    :class="isCursor(row, n) ? 'bg-(--color-surface-sunken)' : ''">
                                                    <span class="font-medium" x-text="p.code"></span>
                                                    <span x-text="p.name"></span>
                                                    <span class="text-2xs text-(--color-ink-muted)" x-text="p.barcode"></span>
                                                </li>
                                            </template>
                                            <li x-show="matches(row).length === 0" class="px-2 py-1 text-(--color-ink-muted)">{{ __('inventory::message.opening_cart_no_match') }}</li>
                                        </ul>
                                        <span x-show="row.error" class="block text-2xs text-(--color-badge-danger-ink)" x-text="row.error"></span>
                                    </td>
                                    {{-- ⭐ IMEI / সিরিয়াল / রং — সারির পিস স্ক্যান (মালিক, ১৬ ডিসেম্বর ২০২৬); পিস যত, পরিমাণ তত --}}
                                    <td>
                                        <button type="button" data-cart-pieces x-on:click="openPieces(row)" :disabled="noProduct(row)"
                                                class="inline-flex h-(--spacing-field-compact) w-full items-center justify-center gap-1 whitespace-nowrap rounded-(--radius-field) border border-(--color-brand-500) px-2 text-xs font-semibold text-(--color-brand-600) hover:bg-(--color-brand-50) disabled:border-(--color-border) disabled:text-(--color-ink-muted)">
                                            <x-ui.icon name="scan" :size="14" />{{ __('inventory::message.opening_pieces_button') }}
                                            <span x-show="hasPieces(row)" x-cloak class="rounded-full bg-(--color-brand-600) px-1.5 text-white" x-text="pieceCount(row)"></span>
                                        </button>
                                        <template x-for="(pc, k) in row.pieces" :key="k">
                                            <span hidden>
                                                <input type="hidden" :name="pieceName(i, k, 'imei1')" :value="pc.imei1">
                                                <input type="hidden" :name="pieceName(i, k, 'imei2')" :value="pc.imei2">
                                                <input type="hidden" :name="pieceName(i, k, 'serial')" :value="pc.serial">
                                                <input type="hidden" :name="pieceName(i, k, 'color')" :value="pc.color">
                                            </span>
                                        </template>
                                    </td>
                                    <td><input :name="name(i, 'qty')" x-model="row.qty" data-cell="qty" type="number" step="any" min="0" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.quantity') }}" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td><input :name="name(i, 'free_qty')" x-model="row.free_qty" data-cell="free" type="number" step="any" min="0" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.free') }}" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right">
                                        {{-- ⭐ ফ্রি পরিমাণের সমান বা বেশি — হলুদ সতর্কতা, আটকানো নয় (৬ অক্টোবর ২০২৬) --}}
                                        <span x-show="freeWarn(row)" x-cloak data-cart-free-warn class="block text-2xs font-medium text-(--color-badge-warning-ink)">{{ __('inventory::message.opening_free_warn') }}</span></td>
                                    <td><input :name="name(i, 'unit_cost')" x-model="row.rate" data-cell="rate" type="number" step="any" min="0" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.opening_rate') }}" x-on:input="priced(row, 'rate')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td><input x-model="row.markup" data-cell="markup" type="number" step="any" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.markup') }}" x-on:input="priced(row, 'markup')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td><input x-model="row.margin" data-cell="margin" type="number" step="any" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.margin') }}" x-on:input="priced(row, 'margin')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td>
                                        <input :name="name(i, 'sales_price')" x-model="row.sales_price" data-cell="sales_price" type="number" step="any" min="0" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.sale_price') }}" x-on:input="priced(row, 'sales_price')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right">
                                        <input type="hidden" :name="name(i, 'pricing_anchor')" :value="row.anchor">
                                        <input type="hidden" :name="name(i, 'pricing_pct')" :value="pctOf(row)">
                                    </td>
                                    <td><input :name="name(i, 'wholesale_price')" x-model="row.wholesale_price" data-cell="wholesale_price" type="number" step="any" min="0" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.wholesale_price') }}" x-on:input="wpriced(row, 'wholesale_price')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td><input x-model="row.wmarkup" data-cell="wmarkup" type="number" step="any" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.wholesale_markup') }}" x-on:input="wpriced(row, 'wmarkup')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td><input x-model="row.wmargin" data-cell="wmargin" type="number" step="any" inputmode="decimal"
                                               aria-label="{{ __('inventory::field.wholesale_margin') }}" x-on:input="wpriced(row, 'wmargin')" x-on:keydown.enter="enter($event, row)"
                                               class="num w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-right"></td>
                                    <td class="num text-right" data-cart-value x-text="valueText(row)"></td>
                                    <td><input :name="name(i, 'batch_no')" x-model="row.batch_no" data-cell="batch_no"
                                               placeholder="{{ __('inventory::message.opening_cart_lot_auto') }}" aria-label="{{ __('inventory::field.batch_no') }}"
                                               x-on:keydown.enter="enter($event, row)" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1"></td>
                                    <td><x-ui.date dense name="expiry_date" bind-name="name(i, 'expiry_date')"
                                               bind-iso="row.expiry_date" bind-model="row.expiry_date" data-cell="expiry_date"
                                               aria-label="{{ __('inventory::field.expiry_date') }}" x-on:keydown.enter="enter($event, row)" /></td>
                                    <td>
                                        <select :name="name(i, 'supplier_id')" x-model="row.supplier_id" data-cell="supplier_id"
                                                aria-label="{{ __('inventory::field.opening_principal') }}" x-on:keydown.enter="enter($event, row)" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                                            <option value="">—</option>
                                            @foreach ($suppliers as $sid => $sname)
                                                <option value="{{ $sid }}">{{ $sname }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-(--color-border) font-semibold" data-cart-totals>
                                <td></td>
                                <td>{{ __('inventory::message.opening_cart_rows') }}: <span class="num" x-text="filledCount"></span></td>
                                <td></td>
                                <td class="num text-right" x-text="totalQty"></td>
                                <td class="num text-right" x-text="totalFree"></td>
                                <td colspan="7" class="text-right">{{ __('inventory::message.opening_cart_value') }}</td>
                                <td class="num text-right" data-cart-total x-text="totalValueText"></td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>


                {{-- ⭐ "আগেই দেওয়া আছে" — মালিক, ২৩ ডিসেম্বর ২০২৬: খোলা মজুদ একবারই; বদলাতে সংশোধনের পাতা, নয়তো বন্ধ (সারি খালি হয়) --}}
                <dialog data-opening-already role="alertdialog" aria-labelledby="opening-already-title" x-on:close="closeAlready()"
                        class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-0 text-(--color-ink) shadow-xl backdrop:bg-black/40">
                    <div class="p-5">
                        <div class="mb-3 flex items-start gap-3">
                            <span class="mt-0.5 text-(--color-badge-warning-ink)"><x-ui.icon name="alert-triangle" :size="20" /></span>
                            <h2 id="opening-already-title" class="font-semibold">{{ __('inventory::message.opening_already_title') }}</h2>
                        </div>
                        <p class="mb-4 text-sm" data-opening-already-text x-text="already.text"></p>
                        <div class="flex justify-end gap-2">
                            <a x-show="already.edit" :href="already.edit" data-opening-already-edit
                               class="inline-flex h-(--spacing-field) items-center rounded-(--radius-field) bg-(--color-brand-600) px-4 text-sm font-semibold text-white hover:bg-(--color-brand-700)">{{ __('inventory::message.opening_already_edit') }}</a>
                            <button type="button" x-on:click="closeAlready()" data-opening-already-close
                                    class="inline-flex h-(--spacing-field) items-center rounded-(--radius-field) border border-(--color-border) px-4 text-sm hover:bg-(--color-surface-sunken)">{{ __('core.action.close') }}</button>
                        </div>
                    </div>
                </dialog>

                {{-- ⭐ স্ক্যানের প্যানেল — স্ক্যানার নিজেই Enter চাপে: IMEI-১ → IMEI-২ → সিরিয়াল → পিস যোগ; রং থেকে যায় পরের পিসেও --}}
                {{-- ⓘ ব্রাউজারের নিজের <dialog> — সবকিছুর উপরে (top layer); আগে fixed div বাঁয়ের মেনুর নিচে ঢুকে "ঠিক আছে" ঢাকত --}}
                <dialog data-scan-panel aria-labelledby="scan-title" x-on:close="closePieces()"
                        class="m-auto w-[min(56rem,calc(100vw-2rem))] max-h-[90vh] overflow-y-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-0 text-(--color-ink) shadow-xl backdrop:bg-black/40">
                    <div class="p-4">
                        <div class="mb-3 flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <h2 id="scan-title" class="font-semibold">{{ __('inventory::message.opening_pieces_title') }}</h2>
                                <p class="truncate text-sm text-(--color-ink-muted)" x-text="scanTitle"></p>
                            </div>
                            <span class="rounded-full bg-(--color-brand-600) px-3 py-1 text-sm font-semibold text-white">{{ __('inventory::message.opening_pieces_count_label') }}: <span x-text="scanCount"></span></span>
                            <button type="button" x-on:click="closePieces()" class="rounded p-1 text-(--color-ink-muted) hover:bg-(--color-surface-sunken)" aria-label="{{ __('core.action.close') }}"><x-ui.icon name="x" :size="18" /></button>
                        </div>
                        <div class="mb-3 flex flex-wrap gap-4 text-sm">
                            <span class="text-(--color-ink-muted)">{{ __('inventory::message.opening_pieces_scan_what') }}</span>
                            <label class="inline-flex items-center gap-1"><input type="checkbox" x-model="scan.useImei1"> IMEI-১</label>
                            <label class="inline-flex items-center gap-1"><input type="checkbox" x-model="scan.useImei2"> IMEI-২</label>
                            <label class="inline-flex items-center gap-1"><input type="checkbox" x-model="scan.useSerial"> {{ __('inventory::message.opening_pieces_serial') }}</label>
                        </div>
                        <div class="grid items-end gap-2 sm:grid-cols-5">
                            <label class="text-xs" x-show="scan.useImei1">IMEI-১<input x-model="scan.imei1" data-scan-field="imei1" x-on:keydown.enter="scanEnter($event, 'imei1')" autocomplete="off" spellcheck="false" inputmode="numeric" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 font-mono text-sm"></label>
                            <label class="text-xs" x-show="scan.useImei2">IMEI-২<input x-model="scan.imei2" data-scan-field="imei2" x-on:keydown.enter="scanEnter($event, 'imei2')" autocomplete="off" spellcheck="false" inputmode="numeric" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 font-mono text-sm"></label>
                            <label class="text-xs" x-show="scan.useSerial">{{ __('inventory::message.opening_pieces_serial') }}<input x-model="scan.serial" data-scan-field="serial" x-on:keydown.enter="scanEnter($event, 'serial')" autocomplete="off" spellcheck="false" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 font-mono text-sm"></label>
                            <label class="text-xs">{{ __('inventory::message.opening_pieces_color') }}<input x-model="scan.color" data-scan-field="color" x-on:keydown.enter="scanEnter($event, 'color')" autocomplete="off" list="opening-piece-colors" placeholder="{{ __('inventory::message.opening_pieces_color_hint') }}" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm"></label>
                            <button type="button" x-on:click="addPiece()" data-scan-add class="inline-flex h-(--spacing-field) items-center justify-center gap-1 rounded-(--radius-field) bg-(--color-brand-600) px-4 text-sm font-semibold text-white hover:bg-(--color-brand-700)"><x-ui.icon name="plus" :size="16" />{{ __('inventory::message.opening_pieces_add') }}</button>
                        </div>
                        <datalist id="opening-piece-colors">@foreach (__('inventory::message.opening_piece_colors') as $c)<option value="{{ $c }}">@endforeach</datalist>
                        <p x-show="scan.error" x-cloak role="alert" class="mt-2 text-sm font-medium text-(--color-badge-danger-ink)" x-text="scan.error"></p>
                        <div class="mt-3 max-h-80 overflow-y-auto rounded-(--radius-field) border border-(--color-border)">
                            <table class="ui-list w-full text-sm">
                                <thead><tr class="border-b border-(--color-border) text-left text-(--color-ink-muted)"><th class="w-10">#</th><th>IMEI-১</th><th>IMEI-২</th><th>{{ __('inventory::message.opening_pieces_serial') }}</th><th>{{ __('inventory::message.opening_pieces_color') }}</th><th class="w-10"></th></tr></thead>
                                <tbody>
                                    <template x-for="(pc, k) in scanPieces" :key="k">
                                        <tr data-scan-piece class="border-b border-(--color-border)/60">
                                            <td class="num text-(--color-ink-muted)" x-text="k + 1"></td>
                                            <td class="font-mono" x-text="pc.imei1"></td>
                                            <td class="font-mono" x-text="pc.imei2"></td>
                                            <td class="font-mono" x-text="pc.serial"></td>
                                            <td x-text="pc.color"></td>
                                            <td><button type="button" x-on:click="removePiece(k)" class="rounded p-1 text-(--color-badge-danger-ink) hover:bg-(--color-badge-danger-bg)" aria-label="{{ __('core.action.delete') }}"><x-ui.icon name="trash" :size="14" /></button></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <p x-show="scanCount === 0" class="p-3 text-sm text-(--color-ink-muted)">{{ __('inventory::message.opening_pieces_empty') }}</p>
                        </div>
                        <div class="mt-3 flex items-center gap-3">
                            <button type="button" x-on:click="closePieces()" data-scan-done class="inline-flex h-(--spacing-field) items-center rounded-(--radius-field) bg-(--color-brand-600) px-5 text-sm font-semibold text-white hover:bg-(--color-brand-700)">{{ __('inventory::message.opening_pieces_done') }}</button>
                            <span class="text-xs text-(--color-ink-muted)">{{ __('inventory::message.opening_pieces_note') }}</span>
                        </div>
                    </div>
                </dialog>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
                    <button type="button" x-on:click="addRows()" class="text-sm text-(--color-brand-600) hover:underline" data-cart-more>
                        {{ __('inventory::message.opening_cart_add') }} (+10)
                    </button>
                </div>
            </form>
        </section>

        {{-- ⭐ স্ক্যান করে খোলা মজুদ — মডেল, দর, তারপর বাক্সের IMEI/সিরিয়াল; স্ক্যানার নিজেই Enter চাপে, তাই প্রতিটা নিজের লাইনে (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
        @if ($serialProducts->isNotEmpty())
        <section data-boxed data-opening-scan class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('inventory::message.opening_scan_title') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('inventory::message.opening_scan_note') }}</p>
            <form method="POST" action="{{ route('inventory.stock.opening.scan') }}" class="grid gap-3">
                @csrf
                <div class="grid gap-3 sm:grid-cols-4">
                    <x-ui.select name="warehouse_id" :label="__('inventory::field.warehouse')"
                                 :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->name()])"
                                 :selected="old('warehouse_id', $mainStore)" placeholder="-" required />
                    <x-ui.field name="trx_date" type="date" :label="__('inventory::field.date')" :value="old('trx_date', now()->toDateString())" />
                    <x-ui.field name="product" list="opening-scan-models" :label="__('inventory::message.opening_scan_product')" :value="old('product')" required autocomplete="off" />
                    <x-ui.field name="unit_cost" type="number" step="0.01" min="0" :label="__('inventory::field.purchase_price')" :value="old('unit_cost')" required />
                </div>
                <datalist id="opening-scan-models">
                    @foreach ($serialProducts as $p)<option value="{{ $p->code }} — {{ $p->name() }}{{ $p->variant_label ? ' — '.$p->variant_label : '' }}{{ $p->barcode ? ' — '.$p->barcode : '' }}"></option>@endforeach
                </datalist>
                <label class="text-sm">
                    <span class="mb-1 block text-(--color-ink-muted)">{{ __('inventory::message.opening_scan_pieces') }}</span>
                    <textarea name="pieces" rows="8" required spellcheck="false" autocomplete="off" data-opening-scan-pieces
                              class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 font-mono tabular-nums">{{ old('pieces') }}</textarea>
                </label>
                @error('pieces')<p role="alert" class="text-sm font-medium text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
                @error('serials')<p role="alert" class="text-sm font-medium text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="two_imei" value="1" @checked(old('two_imei'))>
                    {{ __('inventory::message.opening_scan_two_imei') }}
                </label>
                <div><x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button></div>
            </form>
        </section>
        @endif


        @include('inventory::stock.partials.opening-list')
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
