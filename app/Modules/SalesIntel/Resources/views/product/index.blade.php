{{--
    ⭐ পণ্য ও SKU — নমুনা v4-এর পর্দা ১৪ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ মাথায়: শিরোনাম (ⓘ) · ট্যাব চালু/দর বাকি/বন্ধ (সংখ্যাসহ) · "⤒ Excel থেকে দর"; নিচে পুরো মান-বার আর সারি।
    ⓘ কলাম: কোড · পণ্য · একক · কার্টনে · কোম্পানির দর · ডিস্ট্রিবিউটর দর · দোকানের দর (TP) · কবে থেকে · ⋯। দর না থাকলে লাল "দর নেই"।
--}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;
    $link = fn (string $url, string $text) => new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e($url).'">'.e($text).'</a>');
    $rate = fn ($p, string $key) => $p?->{$key} === null
        ? new HtmlString('<span class="text-(--color-danger)">'.e(__('sales_intel::product.no_price')).'</span>')
        : '৳'.Money::format($p->{$key});
    $tabs = array_map(fn (string $t) => [
        'key' => $t, 'label' => __('sales_intel::product.tab.'.$t), 'count' => $counts[$t],
        'url' => route('sales_intel.products.index', array_filter(['tab' => $t === 'active' ? null : $t, 'q' => $q])), 'active' => $tab === $t,
    ], \App\Modules\SalesIntel\Http\Controllers\ProductController::TABS);
    $columns = [
        // ⓘ সর্বমোট = কয়টা সারি (পুরো ছাঁকা তালিকা) — দাম/সীমার যোগ অর্থহীন, তাই টাকার ঘরে কিছু নয়
        ['key' => 'code', 'label' => __('sales_intel::field.code'), 'total' => 'shown', 'width' => '8rem', 'render' => fn ($p) => $p->code],
        ['key' => 'name', 'label' => __('sales_intel::field.product'), 'render' => fn ($p) => $link(route('sales_intel.products.edit', $p), $p->name_bn ?: $p->name_en)],
        ['key' => 'unit', 'label' => __('sales_intel::product.col_unit'), 'width' => '6rem', 'render' => fn ($p) => $p->unit?->name_bn ?: ($p->unit?->name_en ?: '—')],
        ['key' => 'carton', 'label' => __('sales_intel::product.col_carton'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($p) => $cartons[$p->id] ?? '—'],
        ['key' => 'company_rate', 'label' => __('sales_intel::product.col_company_rate'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($p) => $rate($prices[$p->id] ?? null, 'company_rate')],
        ['key' => 'distributor_rate', 'label' => __('sales_intel::product.col_distributor_rate'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($p) => $rate($prices[$p->id] ?? null, 'distributor_rate')],
        ['key' => 'outlet_rate', 'label' => __('sales_intel::product.col_outlet_rate'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($p) => $rate($prices[$p->id] ?? null, 'outlet_rate')],
        ['key' => 'from', 'label' => __('sales_intel::product.col_from'), 'width' => '8rem', 'render' => fn ($p) => isset($prices[$p->id]) ? $prices[$p->id]->effective_from->format('d-m-Y') : '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.products') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <x-ui.errors />

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.products')" />

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.products')" :info="__('sales_intel::product.info')"
                :count="trans_choice('sales_intel::product.count', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('sales_intel::product.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'code', 'newest'])"
                :filter="false"
                :quiet="['tab']"
                view>
                <x-slot:actions>
                    @if (isset($newProduct['link']))
                        <x-ui.button tone="primary" :href="$newProduct['link']"><span aria-hidden="true">＋</span> {{ __('sales_intel::product.new.button') }}</x-ui.button>
                    @elseif ($newProduct !== null)
                        <x-ui.button type="button" tone="primary" data-opens="si-new-product" aria-haspopup="dialog"><span aria-hidden="true">＋</span> {{ __('sales_intel::product.new.button') }}</x-ui.button>
                    @endif
                    @can('sales_intel.master.manage')
                        <x-ui.button tone="secondary" :href="route('sales_intel.products.index', ['tab' => $tab === 'active' ? null : $tab, 'import' => 1])">
                            <span aria-hidden="true">⤒</span> {{ __('sales_intel::product.import') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        @if (request()->boolean('import') || $errors->has('file'))
            @can('sales_intel.master.manage')
                <form method="POST" action="{{ route('sales_intel.products.import') }}" enctype="multipart/form-data" data-price-import
                      class="flex flex-wrap items-end gap-3 border-b border-(--color-border) p-4">
                    @csrf
                    <div class="text-sm">
                        <span class="mb-1 block font-medium">{{ __('sales_intel::product.import') }}</span>
                        <x-ui.file-input name="file" accept=".csv,text/csv" required />
                        <span class="mt-1 block text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.import_hint') }}</span>
                    </div>
                    <x-ui.button type="submit" tone="primary">{{ __('sales_intel::product.import_go') }}</x-ui.button>
                </form>
            @endcan
        @endif

        <x-ui.table
            :grand="['code' => __('core.list.rows', ['count' => $rows->total()])]"
            :rows="$rows"
            :columns="$columns"
            :view-url=""fn ($p) => route('sales_intel.products.edit', $p)"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::product.none.'.$tab)" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
    </div>

    {{-- ⭐ নমুনা v7 — নতুন পণ্য (শুধু সেলস ইন্টেলিজেন্স সংস্করণে, মজুদের দরজা বন্ধ থাকলে; নইলে বোতামটা মজুদের পাতা খোলে) --}}
    @if ($newProduct !== null && ! isset($newProduct['link']))
        @include('sales_intel::product._new', ['form' => $newProduct])
    @endif
</x-layouts.app>
