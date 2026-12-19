{{-- ⭐ Retail মেনুর প্রমোশনের পাতা — প্রমোশনের অফারের ছাঁকা তালিকা আর "নতুন" লিংক ([[RetailPromosController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'name', 'label' => __('pos::promos.offer'), 'width' => '16rem', 'render' => fn ($p) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('promotion.show', $p)).'">'.e($p->code ? $p->code.' · ' : '').e($p->name_bn ?: $p->name_en).'</a>')],
        ['key' => 'type', 'label' => __('pos::promos.type'), 'width' => '10rem', 'render' => fn ($p) => $p->type->label()],
        ['key' => 'period', 'label' => __('pos::promos.period'), 'width' => '11rem', 'render' => fn ($p) => $p->starts_on?->format('d/m/Y').' – '.$p->ends_on?->format('d/m/Y')],
        ['key' => 'status', 'label' => __('pos::promos.status'), 'width' => '8rem', 'render' => fn ($p) => $p->status->label()],
        ['key' => 'creator', 'label' => __('pos::promos.by'), 'width' => '9rem', 'render' => fn ($p) => $p->creator?->name],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.'.$page) }}</x-slot:title>
    <x-ui.page-header :title="__('pos::menu.'.$page)" :subtitle="__('pos::promos.hint.'.$page)" />

    {{-- ⭐ ঘরের ছাঁচ (মালিক, ১৯ ডিসেম্বর ২০২৬): ছাঁকনি-প্যানেল, টুলবার, প্রতি সারিতে ⋮ (দেখুন, প্রিভিউ, ইতিহাস) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::books.noun')">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('pos::menu.'.$page)" :count="(string) $rows->total()" :columns="$columns" search :search-placeholder="__('pos::promos.offer')" :facets="$filters">
                @if ($newUrl)
                    @can('promotion.create')
                        <x-slot:actions>
                            <x-ui.button :href="$newUrl" tone="primary" icon="plus">{{ __('pos::promos.new') }}</x-ui.button>
                        </x-slot:actions>
                    @endcan
                @endif
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('pos::promos.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :view-url="fn ($p) => route('promotion.show', $p)" />
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
