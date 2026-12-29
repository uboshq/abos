{{-- ⭐ পুরনো পণ্যের বিক্রেতা — তালিকা ([[UsedSellerController::index()]]; মালিক, ২৯ ডিসেম্বর ২০২৬) --}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;

    $title = __('sales::used_seller.title');
    $open = fn ($s) => route('sales.used_seller.show', ['seller' => $s->id]);
    $columns = [
        ['key' => 'name', 'label' => __('sales::used_seller.seller'), 'render' => fn ($s) => new HtmlString('<a href="'.e($open($s)).'" class="font-medium text-(--color-link) hover:underline">'.e($s->name()).'</a>')],
        ['key' => 'phone', 'label' => __('sales::used_seller.phone'), 'render' => fn ($s) => $s->phone ?: '—'],
        ['key' => 'buys', 'label' => __('sales::used_seller.times'), 'numeric' => true, 'render' => fn ($s) => number_format((int) $s->buys)],
        ['key' => 'last_on', 'label' => __('sales::used_seller.last_on'), 'render' => fn ($s) => DateFormat::format($s->last_on)],
        ['key' => 'kept', 'label' => __('sales::used_seller.kept'), 'numeric' => true, 'total' => 'money', 'render' => fn ($s) => Money::format((string) $s->kept, 2)],
        ['key' => 'paid', 'label' => __('sales::used_seller.paid'), 'numeric' => true, 'total' => 'money', 'render' => fn ($s) => Money::format((string) $s->paid, 2)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" :subtitle="__('sales::used_seller.lead')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('sales::used_seller.noun')">
        <div data-boxed data-used-sellers class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="$title" :count="(string) $sellers->total()" :columns="$columns" :search-placeholder="__('sales::used_seller.search')" :facets="$filters"
                    :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'amount_high', 'amount_low'])" />
            </form>
            <x-ui.table :empty="__('sales::used_seller.empty')" :rows="$sellers" :columns="$columns" :compact="\App\Core\Support\Ui::compact()" :grand="$grand"
                :view-url="$open" :row-attributes="fn ($s) => ['data-used-seller' => $s->id]" />
            <x-ui.list-totals :rows="$sellers" :grand="$grand" :columns="$columns" />
            <x-ui.pager :rows="$sellers" />
        </div>
    </x-ui.filter-layout>
</x-layouts.app>
