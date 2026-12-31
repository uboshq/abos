{{--
    ⭐ ডিস্ট্রিবিউটর সারাংশ — নমুনা v4-এর পর্দা ১৫ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ মাথায়: শিরোনাম (ⓘ) · ট্যাব এ মাস/গত মাস/বছর; নিচে মান-বার (খোঁজা, এলাকার ছাঁকনি, সাজানো: বকেয়া, কলাম, ডাউনলোড)।
    ⓘ কলাম: ডিস্ট্রিবিউটর · শুরুর বকেয়া · প্রাইমারি (লিফটিং) · সেকেন্ডারি (IMS) · নিট ডেলিভারি · ফেরত · আদায় (ব্যাংকে মেলা) ·
      বকেয়া এখন · লক্ষ্য অর্জন। পাঁচ ধরনের প্রতিটা অঙ্ক তার এন্ট্রির তালিকায় খোলে; না-মেলা আদায় ছোট করে "অপেক্ষায়"।
--}}
@php
    use App\Core\Support\Money;
    use App\Modules\SalesIntel\Services\TargetPace;
    use Illuminate\Support\HtmlString;
    $f = $from->toDateString();
    $t = $to->toDateString();
    $money = fn ($v) => '৳'.Money::format($v);
    $cell = fn ($d, string $key, string $kind) => \App\Core\Support\Money::isZero($d->{$key})
        ? '—'
        : new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => $kind, 'from' => $f, 'to' => $t, 'si_distributor_id' => $d->id])).'">'.e($money($d->{$key})).'</a>');
    $monthName = fn ($d) => $d->locale(app()->getLocale())->translatedFormat('F Y');
    $tabs = [
        ['key' => 'month', 'label' => $monthName(now()), 'url' => request()->fullUrlWithQuery(['tab' => null, 'page' => null, 'month' => null]), 'active' => $tab === 'month'],
        ['key' => 'last', 'label' => now()->subMonthNoOverflow()->locale(app()->getLocale())->translatedFormat('F'), 'url' => request()->fullUrlWithQuery(['tab' => 'last', 'page' => null, 'month' => null]), 'active' => $tab === 'last'],
        ['key' => 'year', 'label' => __('sales_intel::summary.tab_year'), 'url' => request()->fullUrlWithQuery(['tab' => 'year', 'page' => null, 'month' => null]), 'active' => $tab === 'year'],
    ];
    $columns = [
        ['key' => 'name', 'label' => __('sales_intel::field.distributor'),
         'render' => fn ($d) => new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.distributors.show', $d->id)).'">'.e($d->name).'</a>')],
        ['key' => 'opening', 'total' => 'money', 'label' => __('sales_intel::summary.col_opening'), 'numeric' => true, 'render' => fn ($d) => $money($d->opening)],
        ['key' => 'primary_total', 'total' => 'money', 'label' => __('sales_intel::summary.col_primary'), 'numeric' => true, 'render' => fn ($d) => $cell($d, 'primary_total', 'primary')],
        ['key' => 'secondary_total', 'total' => 'money', 'label' => __('sales_intel::summary.col_secondary'), 'numeric' => true, 'render' => fn ($d) => $cell($d, 'secondary_total', 'secondary')],
        ['key' => 'delivery_total', 'total' => 'money', 'label' => __('sales_intel::summary.col_delivery'), 'numeric' => true, 'render' => fn ($d) => $cell($d, 'delivery_total', 'delivery')],
        ['key' => 'return_total', 'total' => 'money', 'label' => __('sales_intel::summary.col_return'), 'numeric' => true, 'render' => fn ($d) => $cell($d, 'return_total', 'return')],
        ['key' => 'collected', 'total' => 'money', 'label' => __('sales_intel::summary.col_collected'), 'numeric' => true,
         'render' => function ($d) use ($cell, $money) {
             $main = $cell($d, 'collected', 'collection');
             $html = $main instanceof HtmlString ? $main->toHtml() : e($main);
             if (! Money::isZero($d->pending)) {
                 // ⓘ ব্যাংকে না-মেলা দাবি — বকেয়ায় গোনা নয়, কেবল জানানো; চাপলে আদায়ের "মেলানোর অপেক্ষায়" তালিকা
                 $html .= '<a class="block text-2xs text-(--color-ink-muted) hover:underline" href="'.e(route('sales_intel.collections.index', ['tab' => 'claimed', 'q' => $d->name])).'">'
                     .e(__('sales_intel::summary.pending', ['amount' => $money($d->pending)])).'</a>';
             }

             return new HtmlString($html);
         }],
        ['key' => 'due', 'total' => 'money', 'label' => __('sales_intel::summary.col_due'), 'numeric' => true, 'render' => fn ($d) => new HtmlString('<b>'.e($money($d->due)).'</b>')],
        ['key' => 'achieved', 'label' => __('sales_intel::summary.col_achieved'), 'numeric' => true, 'width' => '7rem',
         'render' => function ($d) {
             $p = $d->target === null ? null : TargetPace::achievement((string) $d->primary_total, (string) $d->target);

             return $p === null ? '—' : Money::round($p, 1).'%';
         }],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.distributor_summary') }}</x-slot:title>

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.distributor_summary')" />

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.distributor_summary')" :info="__('sales_intel::summary.info')"
                :count="__('sales_intel::summary.period', ['from' => $from->format('d-m-Y'), 'to' => $to->format('d-m-Y')])"
                :columns="$columns"
                :search-placeholder="__('sales_intel::summary.search')"
                :sort="['due' => __('sales_intel::summary.sort_due'), 'name_az' => __('core.list_sort.name_az'), 'primary' => __('sales_intel::summary.sort_primary')]"
                :facets="$filters"
                :quiet="['tab']" />
        </form>

        <x-ui.table
            :rows="$rows"
            :columns="$columns"
            :grand="$totals"
            :view-url="fn ($d) => route('sales_intel.distributors.show', $d->id)"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::summary.none')" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :grand="$totals" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
