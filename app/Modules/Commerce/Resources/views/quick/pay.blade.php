{{-- ⭐ D7 (29 Dec 2026) — রাইডারের পাওনা আর হাতে থাকা COD ([[QuickCommerce::paySheet()]]); টাকা হিসাবের পেমেন্ট ভাউচারে --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $rows = collect($rows);
    $riderOf = fn ($row) => $riders->get($row->rider_id);
    $columns = [
        ['key' => 'rider', 'label' => __('commerce::quick.rider'), 'width' => '12rem',
         'render' => fn ($row) => new HtmlString(e($riderOf($row)?->name).'<br><span class="text-xs text-(--color-ink-muted)">'.e($riderOf($row)?->phone).'</span>')],
        ['key' => 'drops', 'label' => __('commerce::quick.drops'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($row) => (string) $row->drops],
        ['key' => 'pay', 'label' => __('commerce::quick.due'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($row) => Money::format($row->pay, 2)],
        ['key' => 'cash', 'label' => __('commerce::quick.cash_held'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($row) => Money::format($row->cash, 2)],
        ['key' => 'settle', 'label' => __('commerce::quick.settle'), 'width' => '20rem',
         'render' => fn ($row) => $riderOf($row) ? view('commerce::quick.partials.settle', ['rider' => $riderOf($row)]) : null],
    ];
    $recentColumns = [
        ['key' => 'settled_at', 'label' => __('commerce::quick.settled_at'), 'width' => '10rem', 'render' => fn ($run) => $run->settled_at?->format('d M Y H:i')],
        ['key' => 'rider', 'label' => __('commerce::quick.rider'), 'width' => '11rem', 'render' => fn ($run) => $run->rider?->name],
        ['key' => 'order', 'label' => __('commerce::quick.order'), 'width' => '9rem', 'render' => fn ($run) => $run->order?->salesOrder?->document_no],
        ['key' => 'settled_ref', 'label' => __('commerce::quick.ref'), 'width' => '9rem'],
        ['key' => 'pay', 'label' => __('commerce::quick.due'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($run) => Money::format($run->pay, 2)],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($row) => CommerceRowMenu::menu((string) $riderOf($row)?->name, Money::format($row->pay, 2), null, null, [
        $riderOf($row)?->phone ? ['label' => (string) $riderOf($row)->phone, 'icon' => 'phone', 'url' => 'tel:'.$riderOf($row)->phone] : null,
    ]);
    $recentMenu = fn ($run) => CommerceRowMenu::menu((string) $run->settled_ref, (string) $run->rider?->name,
        $run->online_order_id ? route('commerce.order.show', $run->online_order_id) : null, $run->order?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quick.pay_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::quick.pay_note') }}</p>
        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::quick.pay_title')" :count="(string) $rows->count()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::quick.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
        </div>

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::quick.recent')" :count="(string) $recent->count()" :columns="$recentColumns" />
            <x-ui.table :row-menu="$recentMenu" :empty="__('commerce::quick.none')" :rows="$recent" :compact="\App\Core\Support\Ui::compact()" :columns="$recentColumns" />
            <x-ui.list-totals :rows="$recent" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
