{{-- ⭐ গ্যাপ ১৮ — একসাথে তোলার তালিকা আর প্যাকিং স্লিপ ([[PickListController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $query = array_filter(['shop' => $filters['shop'], 'fulfilment' => $filters['fulfilment']]);

    $qty = fn ($p) => rtrim(rtrim(\App\Core\Support\Money::round($p['qty'], 4), '0'), '.');
    $rows = collect($picks);
    $columns = [
        ['key' => 'product', 'label' => __('commerce::pick_list.col.product'), 'width' => '18rem', 'render' => fn ($p) => $p['code'].' · '.$p['name']],
        ['key' => 'qty', 'label' => __('commerce::pick_list.col.qty'), 'width' => '7rem', 'align' => 'end', 'render' => $qty],
        ['key' => 'orders', 'label' => __('commerce::pick_list.col.orders'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($p) => (string) $p['orders']],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('shop', __('commerce::pick_list.shop'), $shops->mapWithKeys(fn ($s) => [(string) $s->id => $s->code.' · '.$s->name()])->all(), __('commerce::pick_list.all')),
        \App\Core\ListFilter\Facets::pick('fulfilment', __('commerce::pick_list.fulfilment'),
            collect(\App\Modules\Commerce\Support\Fulfilment::cases())->mapWithKeys(fn ($f) => [$f->value => __('commerce::order.fulfilment.'.$f->value)])->all(), __('commerce::pick_list.all')),
    ]);
    $rowMenu = fn ($p) => CommerceRowMenu::menu($p['code'].' · '.$p['name'], $qty($p), null, (string) $p['code']);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::pick_list.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::pick_list.intro', ['max' => $max]) }}</p>

        @if ($orders->isNotEmpty())
            <div class="flex flex-wrap gap-4 text-sm">
                <a href="{{ route('commerce.order.pick_list.print', $query + ['kind' => 'pick']) }}" target="_blank" rel="noopener" class="underline">{{ __('commerce::pick_list.print_pick') }}</a>
                <a href="{{ route('commerce.order.pick_list.print', $query + ['kind' => 'slips']) }}" target="_blank" rel="noopener" class="underline">{{ __('commerce::pick_list.print_slips') }}</a>
            </div>
        @endif

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::pick_list.count', ['n' => $orders->count()])" :count="(string) $rows->count()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::pick_list.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
