{{-- খোলা মজুদের বসানো সারি — পাতার তালিকা-অংশ; বার কেবল প্যানেল থাকলে (তিন ABOS রূপ)। চাই: $entered, $columns, $total, $shownTotal, $showCost, $facetPanel --}}
<section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
    <div class="flex items-baseline justify-between border-b border-(--color-border) px-4 py-3">
        <h2 class="font-semibold">{{ __('inventory::message.opening_total') }}</h2>
        <span class="num font-semibold">{{ $showCost ? \App\Core\Support\Money::format($total) : \App\Core\Security\FieldSecurity::mask() }}</span>
    </div>


    <x-ui.table
        :empty="__('inventory::message.opening_none')"
        :rows="$entered"
        compact
        :totals="true ? ['value' => $showCost ? \App\Core\Support\Money::format($shownTotal) : \App\Core\Security\FieldSecurity::mask()] : []"
        :totals-label="__('inventory::message.opening_total')"
        :columns="$columns" />

    {{-- ⓘ উপরের "মোট" এই পাতার নয়, সবটার — পেজারের সীমা আর
         ওই সংখ্যাটা তাই ইচ্ছাকৃতভাবে দুইটা আলাদা কথা বলে। --}}
    <x-ui.pager :rows="$entered" />
    {{-- ⓘ মোট মূল্য উপরের মতোই সবটার, আর দর লুকানো থাকলে ঢাকা --}}
    <x-ui.list-totals :rows="$entered" :totals="[['label' => __('inventory::message.opening_total'), 'value' => $showCost ? \App\Core\Support\Money::format($shownTotal) : \App\Core\Security\FieldSecurity::mask()]]" />
</section>
