{{--
    ⭐ প্ল্যাটফর্মের সব তালিকার একই ছাঁচ — এক লাইনে: নাম · ছাঁকনি · খোঁজা · সাজানো · দৃশ্য · কলাম · নামান (Excel/প্রিন্ট) · "+ নতুন"
    (মালিক, ১৬ ডিসেম্বর ২০২৬: "সবগুলো চেক করে ঠিক করো")। পাতা দেয়: $barTitle, $filters, $columns, $rows, $sortKeys; চাইলে
    $new = [লেখা, ঠিকানা] (ঠিকানা "#…" হলে একই পাতার প্যানেল খোলে), $rowMenu, $empty, $badge।
--}}
<section data-platform-list>
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels($sortKeys)" :facets="$filters" :columns="$columns">
                <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ $barTitle }}</h1>{!! $badge ?? '' !!}</x-slot:start>
                @if ($new ?? null)
                    <x-slot:end><x-ui.button tone="primary" icon="plus" :href="$new[1]">{{ $new[0] }}</x-ui.button></x-slot:end>
                @endif
            </x-ui.toolbar>
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :empty="$empty ?? __('platform.dash.none')" :row-menu="$rowMenu ?? null" />
    </div>
    </x-ui.filter-layout>
    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</section>
