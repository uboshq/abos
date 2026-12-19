{{-- ⭐ বিউটি — গ্রুপের এক পাতা ([[GroupReportController]], [[BeautyGroupReport]]): কোম্পানি ধরে এক সারি, নিচে যোগ; খাতা মেশে না --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $columns = [
        ['key' => 'name', 'label' => __('beauty::group.company'), 'width' => '14rem'],
        ['key' => 'service', 'label' => __('beauty::group.service'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($c) => $money($c['service'])],
        ['key' => 'product', 'label' => __('beauty::group.product'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($c) => $money($c['product'])],
        ['key' => 'billed', 'label' => __('beauty::group.billed'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($c) => $money($c['billed'])],
        ['key' => 'bills', 'label' => __('beauty::group.bills'), 'numeric' => true, 'width' => '5rem'],
        ['key' => 'booked', 'label' => __('beauty::group.booked'), 'numeric' => true, 'width' => '5rem'],
        ['key' => 'served', 'label' => __('beauty::group.served'), 'numeric' => true, 'width' => '5rem'],
        ['key' => 'no_show', 'label' => __('beauty::group.no_show'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($c) => $c['no_show'].' ('.$c['no_show_rate'].'%)'],
        ['key' => 'guests', 'label' => __('beauty::group.guests'), 'numeric' => true, 'width' => '5rem'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::group.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::group.title')" :subtitle="$from->format('d/m/Y').' — '.$to->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2" data-group-filter>
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::group.from') }}</span>
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::group.to') }}</span>
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::group.show') }}</x-ui.button>
    </form>

    <section data-boxed data-group-companies class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
        {{-- ⓘ কোম্পানি ধরে যোগফলের সারি — কোনো একটা রেকর্ড নয়, তাই ⋮ মেনু নেই (মালিকের নিয়ম: শুধু মোটের ছকে মেনু লাগে না) --}}
        <x-ui.table :empty="__('beauty::group.empty')" :rows="$companies" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($c) => ['data-group-company' => $c['id']]" />
        <x-ui.list-totals :rows="count($companies)" :totals="[
            ['label' => __('beauty::group.billed'), 'value' => $money($total['billed']), 'tone' => 'ok'],
            ['label' => __('beauty::group.booked'), 'value' => (string) $total['booked']],
            ['label' => __('beauty::group.no_show'), 'value' => $total['no_show'].' ('.$total['no_show_rate'].'%)', 'tone' => 'bad'],
        ]" />
    </section>
</x-layouts.app>
