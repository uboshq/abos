{{--
    ⭐ ডিপোর মজুদ — পরিকল্পনার গ-৫ (নমুনা v6-এর পর্দা ২৪: "ডিপোর মজুদ · দেখবেন: NSM · দিনশেষে পণ্য ধরে কত আছে")।
    ⓘ কলাম: ডিপো · পণ্যের কোড · পণ্য · পরিমাণ (এককে) · কবে (মজুদের দিন) · কখন এল।
    ⓘ ডিফল্টে প্রতিটা ডিপোর শেষ পাঠানো দিন; বারে একটা তারিখ বাছলে কেবল সেই দিনের ছবি।
    ⓘ শূন্যও একটা মজুদ ("শেষ") — খালি ঘর নয়; যে পণ্যের কোনো খবর নেই সেটা তালিকাতেই নেই।
--}}
@php
    use Illuminate\Support\HtmlString;
    $columns = [
        ['key' => 'distributor', 'label' => __('sales_intel::field.distributor'),
         'render' => fn ($s) => new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2" href="'.e(route('sales_intel.distributors.show', $s->distributor_id)).'">'.e($s->distributor_name).'</a>')],
        ['key' => 'code', 'label' => __('sales_intel::stock.col_code'), 'width' => '8rem',
         'render' => fn ($s) => new HtmlString('<span class="font-mono" translate="no">'.e($s->product_code).'</span>')],
        ['key' => 'product', 'label' => __('sales_intel::stock.col_product'), 'render' => fn ($s) => $s->product_bn ?: $s->product_en],
        ['key' => 'qty', 'label' => __('sales_intel::stock.col_qty'), 'numeric' => true, 'width' => '8rem',
         'render' => fn ($s) => bccomp((string) $s->qty, '0', 3) === 0
            ? new HtmlString('<span class="text-(--color-badge-danger-ink)">'.e(__('sales_intel::stock.out')).'</span>')
            : rtrim(rtrim((string) $s->qty, '0'), '.')],
        ['key' => 'as_of', 'label' => __('sales_intel::stock.col_as_of'), 'width' => '8rem', 'render' => fn ($s) => $s->as_of->format('d-m-Y')],
        ['key' => 'came', 'label' => __('sales_intel::stock.col_came'), 'width' => '10rem', 'render' => fn ($s) => $s->updated_at?->format('d-m-Y H:i') ?? '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.stock') }}</x-slot:title>

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.stock')" :info="__('sales_intel::stock.info')"
                :count="$on ? __('sales_intel::stock.on_day', ['date' => $on->format('d-m-Y')]) : __('sales_intel::stock.last_day')"
                :columns="$columns"
                :search-placeholder="__('sales_intel::stock.search')" :facets="$filters" />
            <div class="flex flex-wrap items-end gap-2 px-4">
                @if ($on)
                    <a href="{{ route('sales_intel.stock.index') }}" class="text-sm text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('sales_intel::stock.back_to_last') }}</a>
                @endif
            </div>
        </form>

        <x-ui.table :view-url="fn ($s) => route('sales_intel.distributors.show', $s->distributor_id)"
            :rows="$rows"
            :columns="$columns"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::stock.none')" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
