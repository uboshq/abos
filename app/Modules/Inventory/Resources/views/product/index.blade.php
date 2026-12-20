{{--
    পণ্য তালিকা।

    এখানে মজুদের সংখ্যা দেখানো হয় না, ইচ্ছাকৃতভাবে: এটা পণ্যের মাস্টার,
    আর মজুদ গুদামভেদে আলাদা। একটা "মোট মজুদ" কলাম দিলে ব্যবহারকারী ওটাকে
    "আমার শাখায় কত" ভেবে নিতেন। মজুদের নিজের পর্দা আছে, গুদামের ফিল্টার সহ।
--}}
@php
    /*
     * কলামগুলো একবার, দুই জায়গায়।
     *
     * টেবিল এগুলো এঁকে, আর টুলবারের Columns মেনু এগুলোর নাম দেখিয়ে
     * টিক তোলার সুযোগ দেয়। আগে তালিকাটা কেবল টেবিলের ভেতরে ইনলাইনে
     * ছিল, তাই টুলবার জানতই না কোন কলামগুলো আছে — আর Columns বোতামটা
     * কোনো পর্দাতেই দেখা যেত না।
     *
     * দুই জায়গায় হাতে লিখলে একদিন একটায় কলাম যোগ হত আর অন্যটায় নয়,
     * তাই একটাই তালিকা।
     */
    /*
     * ⭐ ক্রম নম্বর, সবার বাঁয়ে — মালিক, ৫ অক্টোবর ২০২৬: "product list er bame SL no daw"।
     * ⓘ পাতা ধরে চলে: দ্বিতীয় পাতা ৫১ থেকে, প্রথম পাতার পরে। পণ্যের আইডি নয় — আইডি ফাঁক রেখে চলে, আর
     * গোনার কাজে আসে না।
     */
    $serial = $products->getCollection()->values()
        ->mapWithKeys(fn ($p, $i) => [$p->id => ($products->firstItem() ?? 1) + $i]);

    $columns = [
        [
            'key' => 'serial',
            'label' => __('core.table.serial'),
            'numeric' => true,
            'width' => '3rem',
            'render' => fn ($p) => $serial[$p->id] ?? '',
        ],
        [
            'key' => 'code',
            'label' => __('inventory::field.code'),
            'width' => '8rem',
            'render' => fn ($p) => view('inventory::partials.code-link', ['product' => $p]),
        ],
        [
            'key' => 'brand_id',
            'label' => __('inventory::field.brand'),
            'width' => '7rem',
            /*
             * সংযুক্ত ব্র্যান্ড, না থাকলে পুরনো মুক্ত-লেখাটা।
             *
             * ⚠️ `brandRow`, `brand` নয় — `brand` টেবিলের একটা কলামের
             * নামও, আর সম্পর্কের নাম এক হলে Eloquent ওটা ঢেকে দিত
             * (কারণটা মডেলে লেখা)।
             *
             * fallback-টা জরুরি: যে সারিগুলো তালিকা আসার আগে হাতে লেখা
             * হয়েছিল, তাদের `brand_id` নেই কিন্তু নামটা আছে। কেবল
             * সম্পর্কটা দেখালে ওই সারিগুলো খালি দেখাত — আর সেটা
             * "ডেটা হারিয়ে গেছে" বলে পড়া হত।
             */
            'render' => fn ($p) => $p->brandRow?->name() ?? $p->brand,
        ],
        [
            'key' => 'name_en',
            'label' => __('inventory::field.name'),
            'width' => '13rem',
            'render' => fn ($p) => $p->name(),
        ],
        ['key' => 'barcode', 'label' => __('inventory::field.barcode'), 'width' => '8rem'],
        [
            'key' => 'category_id',
            'label' => __('inventory::field.category'),
            'width' => '7rem',
            'render' => fn ($p) => $p->categoryRow?->name() ?? $p->category,
        ],
        [
            'key' => 'unit_id',
            'label' => __('inventory::field.unit'),
            'width' => '4.5rem',
            'render' => fn ($p) => $p->unit?->name(),
        ],
        [
            'key' => 'purchase_price',
            'label' => __('inventory::field.purchase_price'),
            'numeric' => true,
            'width' => '6.5rem',
            'render' => fn ($p) => \App\Core\Support\Money::format($p->purchase_price),
        ],
        [
            'key' => 'sale_price',
            'label' => __('inventory::field.sale_price'),
            'numeric' => true,
            'width' => '6.5rem',
            'render' => fn ($p) => \App\Core\Support\Money::format($p->sale_price),
        ],
        /*
         * মার্জিন ও মার্কআপ — সংরক্ষিত নয়, প্রতিবার হিসাব করা।
         *
         * সূত্র দুইটা [[Margin]]-এ, আর সেখানেই একমাত্র জায়গা: তালিকা ও
         * ফর্ম দুই জায়গায় আলাদা করে লিখলে একদিন একটা বদলাত আর অন্যটা
         * পুরনো সূত্রে থেকে যেত — একই পণ্যে দুই পর্দায় দুই সংখ্যা।
         *
         * ⚠️ `null` আর `0` এক জিনিস নয়, আর তালিকায় আলাদা দেখাতেই হবে:
         *
         *     null  →  "—"   হিসাবই করা যায় না (ভাগের নিচে শূন্য)
         *     0     →  "০%"  হিসাব হয়েছে, লাভ নেই
         *
         * একটাকে অন্যটা দেখালে "দর বসানোই হয়নি" আর "দরে লাভ নেই" —
         * এই দুইটা আলাদা অবস্থা এক দেখাত, আর মালিক ভুল পণ্যটার পিছনে
         * সময় দিতেন।
         *
         * তাই null যাচাইটা আগে — `(float) null` = 0, অর্থাৎ চেক না করলে
         * "হিসাব করা যায় না" নীরবে "০%" হয়ে যেত।
         */
        [
            'key' => 'margin',
            'label' => __('inventory::field.margin'),
            'numeric' => true,
            'width' => '5rem',
            'render' => function ($p) {
                $v = \App\Modules\Inventory\Support\Margin::margin($p->purchase_price, $p->sale_price);

                return $v === null ? '—' : \App\Core\Support\Money::format($v).'%';
            },
        ],
        [
            'key' => 'markup',
            'label' => __('inventory::field.markup'),
            'numeric' => true,
            'width' => '5rem',
            'render' => function ($p) {
                $v = \App\Modules\Inventory\Support\Margin::markup($p->purchase_price, $p->sale_price);

                return $v === null ? '—' : \App\Core\Support\Money::format($v).'%';
            },
        ],
        [
            'key' => 'is_active',
            'label' => __('inventory::field.state'),
            'width' => '5.5rem',
            'render' => fn ($p) => view('inventory::partials.state-badge', ['record' => $p]),
        ],
        [
            'key' => 'actions',
            'label' => __('core.table.action_menu'),
            'width' => '8rem',
            'render' => fn ($p) => view('inventory::partials.product-actions', ['product' => $p]),
        ],
    ];

    /*
     * ক্রয়মূল্য — আর তার সাথে মার্জিন ও মার্কআপ — কেবল অনুমতিওয়ালার।
     *
     * ── কেন তিনটাই, একটা নয় ─────────────────────────────────────────
     * ঘোষণাটা কেবল `purchase_price`-এর উপর (মডিউলের `sensitive_fields`),
     * কিন্তু **মার্জিন ও মার্কআপ ওই সংখ্যারই অন্য চেহারা**: বিক্রয় দর
     * পর্দাতেই আছে, তাই মার্জিন থেকে ক্রয়মূল্য এক ধাপে বেরিয়ে আসে।
     * একটা লুকিয়ে বাকি দুইটা রাখলে লুকানোটা অলংকার হত।
     *
     * ── কেন কলামটাই সরানো, খালি ঘর নয় ───────────────────────────────
     * ⚠️ **কলামের অস্তিত্বই খবর।** "ক্রয়মূল্য" শিরোনামের নিচে খালি ঘর
     * দেখলে ব্যবহারকারী জানেন সংখ্যাটা আছে, কেবল তাঁকে দেখানো হচ্ছে না —
     * আর তখন সেটা জিজ্ঞেস করে বা অন্য পথে বের করে নেওয়ার চেষ্টা শুরু হয়।
     *
     * ── আর এটা টুলবারও ঠিক করে দেয় ──────────────────────────────────
     * Columns মেনু এই একই `$columns` পড়ে, তাই অনুমতিহীন ব্যবহারকারী
     * তালিকাটাতেও নাম তিনটা দেখেন না। **নাহলে মেনুটা নিজেই বলে দিত
     * কী কী লুকানো আছে** — যেটা লুকানোর উদ্দেশ্যটাই নষ্ট করত।
     *
     * ⓘ পণ্যের পাতা বিক্রয়কর্মীও খোলেন, খুলতেই হয় — নাহলে বিক্রি করবেন
     * কী করে। **পাতাটা বন্ধ করা উত্তর নয়, ঘরটা বন্ধ করা উত্তর।**
     */
    if (! \App\Core\Security\FieldSecurity::visible(
        \App\Modules\Inventory\Models\Product::class,
        'purchase_price',
    )) {
        $columns = array_values(array_filter(
            $columns,
            fn (array $column) => ! in_array(
                $column['key'],
                ['purchase_price', 'margin', 'markup'],
                true,
            ),
        ));
    }

    /*
     * ⭐ একসাথে কাজের বার, ধাপ ২ — মালিক, ১৯ নভেম্বর ২০২৬ (নমুনা Q2W6mM3S v3; [[BulkRun]], [[x-ui.bulk-form]])।
     * ⓘ পণ্য মাস্টার, খসড়া নয় — পাঠানো/বাতিল/অনুমোদন নেই; কেবল "ছাপুন · Excel", বাছা সারি, এই তালিকার নিজের প্রশ্নে
     *   (শাখার দেয়াল আর ক্রয়মূল্যের ঘর-পাহারা অটুট — [[ListExport::picked()]])। রপ্তানির চাবি না থাকলে ঘরও নেই —
     *   নইলে বারহীন টিক-বাক্স বসত আর ধাপ ১-এর পাতার বারটাও সরে যেত।
     * ⛔ কেবল তিন ABOS রূপে; রপ্তানির আঁকায় টিক-বাক্সের কলাম নয় (ফাইলে খালি "বাছুন" কলাম হত)।
     */
    $bulk = \App\Core\Bulk\BulkRun::showsHere()
        && (auth()->user()?->can('system_admin.list.export') ?? false)
        && ! request()->filled('export');

    if ($bulk) {
        array_unshift($columns, \App\Core\Bulk\BulkRun::pickColumn('product-bulk', fn ($p) => trim($p->code.' '.$p->name_en)));
    }

    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের ঘরগুলো, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $facetPanel = $filters ?? \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::flag('inactive', __('inventory::action.show_inactive')),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::menu.products') }}</x-slot:title>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    {{-- ⭐ নতুন দোকানের শুরুর প্যাক (মালিক, ১৩ ডিসেম্বর ২০২৬; নমুনা পর্দা ৩) — পণ্য একটাও নেই, আর প্ল্যাটফর্মে প্রকাশিত মডেল আছে --}}
    @can('create', \App\Modules\Inventory\Models\Product::class)
        @if (! \App\Modules\Inventory\Models\Product::query()->exists() && \App\Core\Platform\Catalog\CatalogModel::query()->published()->exists())
            @php
                $starterBrands = \App\Core\Platform\Catalog\CatalogBrand::query()->whereHas('models', fn ($q) => $q->published())->count();
                $starterCategories = \App\Core\Platform\Catalog\CatalogCategory::query()->whereHas('models', fn ($q) => $q->published())->count();
            @endphp
            <section data-catalog-starter class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-5">
                <h2 class="text-lg font-semibold">{{ __('inventory::catalog.starter_hello') }}</h2>
                <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.starter_note') }}</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <form method="POST" action="{{ route('inventory.product.catalog.starter.store') }}" class="flex flex-col justify-between gap-3 rounded-(--radius-card) border border-(--color-border) p-4">
                        @csrf
                        <span><b class="block">{{ __('inventory::catalog.starter_lists') }}</b><span class="text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.starter_lists_note', ['brands' => $starterBrands, 'categories' => $starterCategories]) }}</span></span>
                        <x-ui.button tone="primary" type="submit" class="self-start">{{ __('inventory::catalog.starter_lists') }}</x-ui.button>
                    </form>
                    <div class="flex flex-col justify-between gap-3 rounded-(--radius-card) border border-(--color-border) p-4">
                        <span><b class="block">{{ __('inventory::catalog.starter_pick') }}</b><span class="text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.starter_pick_note') }}</span></span>
                        <x-ui.button tone="secondary" :href="route('inventory.product.catalog.index')" class="self-start">{{ __('inventory::catalog.title') }}</x-ui.button>
                    </div>
                </div>
            </section>
        @endif
        {{-- ⭐ নতুন মডেলের খবর (নমুনা পর্দা ৪) — নিজের ব্র্যান্ডের, গত ৩০ দিনে প্রকাশিত, এখনো না-আনা --}}
        @php $catalogNews = count(app(\App\Modules\Inventory\Services\CatalogCopy::class)->newForThisShop()); @endphp
        @if ($catalogNews > 0)
            <a data-catalog-news href="{{ route('inventory.product.catalog.index', ['new' => 1]) }}"
               class="mb-4 flex items-center justify-between gap-3 rounded-(--radius-field) bg-(--color-badge-info-bg) px-4 py-2 text-sm text-(--color-badge-info-ink) hover:underline">
                <span>{{ __('inventory::catalog.news', ['count' => $catalogNews]) }}</span><span aria-hidden="true">→</span>
            </a>
        @endif
    @endcan

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    {{-- ⭐ বানান ভুলেও — কাছাকাছি পণ্য (মালিক, ২১ ডিসেম্বর ২০২৬) --}}
    @if (! empty($nearMiss))
        <div class="mb-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3 text-sm" data-near-miss>
            <span class="text-(--color-ink-muted)">{{ __('sales::counter.did_you_mean') }}</span>
            @foreach ($nearMiss as $p)
                <a href="{{ route('inventory.product.show', $p) }}" class="ms-2 inline-block font-medium text-(--color-link) hover:underline">{{ $p->name() }}</a>
            @endforeach
        </div>
    @endif
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('inventory::menu.products')" :count="trans_choice('inventory::message.count', $products->total(), ['count' => $products->total()])"
                :search-placeholder="__('inventory::message.search_placeholder')"
                :sort="$sortOptions"
                :columns="$columns"
                :facets="$facetPanel"
                view>
        <x-slot:actions>
            @can('create', \App\Modules\Inventory\Models\Product::class)
                    {{-- ⭐ রেডিমেড ক্যাটালগ (মালিক, ১৩ ডিসেম্বর ২০২৬) — প্ল্যাটফর্মে প্রকাশিত মডেল থাকলেই বোতাম --}}
                    @if (\App\Core\Platform\Catalog\CatalogModel::query()->published()->exists())
                        <x-ui.button tone="secondary" icon="download" :href="route('inventory.product.catalog.index')" data-from-catalog>
                            {{ __('inventory::catalog.title') }}
                        </x-ui.button>
                    @endif
                    {{-- ⭐ Excel থেকে পণ্য, পাশে নমুনা (MRG, ২১ ডিসেম্বর ২০২৬) — ধরনটা আগে থেকে বাছা --}}
                    @can('system_admin.import.manage')
                        <x-ui.button tone="secondary" :href="route('system_admin.import.template', ['kind' => 'product'])" data-product-template>
                            ↓ {{ __('core.import.template') }}
                        </x-ui.button>
                        <x-ui.button tone="secondary" :href="route('system_admin.import.index', ['kind' => 'product'])" data-product-import>
                            {{ __('core.import.from_excel') }}
                        </x-ui.button>
                        {{-- ⭐ এখনকার দামসহ ফাইল, বদলে ফেরত (MRG, ২১ ডিসেম্বর ২০২৬; [[PriceUpdateImporter]]) --}}
                        @can('inventory.product.update')
                            <x-ui.button tone="secondary" :href="route('system_admin.import.index', ['kind' => 'price_update'])" data-price-file>
                                {{ __('inventory::price_file.button') }}
                            </x-ui.button>
                        @endcan
                    @endcan
                    <x-ui.button tone="primary" icon="plus" :href="route('inventory.product.create')">
                        {{ __('inventory::action.new_product') }}
                    </x-ui.button>
                @endcan
        </x-slot:actions>
            </x-ui.toolbar>
        </form>

        @if ($bulk)
            <x-ui.bulk-form id="product-bulk" />
        @endif

        <x-ui.table
            :empty="$q ? __('core.empty.no_results') : __('inventory::message.none_yet')"
            :rows="$products"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$products" />
        <x-ui.list-totals :rows="$products" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
