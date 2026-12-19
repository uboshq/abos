{{--
    ⭐ অনলাইন দোকানের তালিকা — ডিজিটাল কমার্স D1 (নমুনার পর্দা ২, মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।
    ⓘ পুরো মান-বার: খোঁজা, ছাঁকনি (অবস্থা), সাজানো, দেখা, কলাম; সারিতে কোড আর নাম দুটোই দোকানের পাতা খোলে।
--}}
@php
    $edit = fn ($s) => '<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('commerce.shop.edit', $s)).'">';
    // ⓘ পুরো শ্রেণি-নাম লেখা — Tailwind জোড়া-লাগানো নাম খুঁজে পায় না
    $tone = [
        'draft' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
        'live' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'closed' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $columns = [
        ['key' => 'code', 'label' => __('commerce::shop.field.code'), 'width' => '8rem',
         'render' => fn ($s) => new \Illuminate\Support\HtmlString($edit($s).e($s->code).'</a>')],
        ['key' => 'name', 'label' => __('commerce::shop.field.name'),
         'render' => fn ($s) => new \Illuminate\Support\HtmlString($edit($s).e($s->name()).'</a>')],
        ['key' => 'domain', 'label' => __('commerce::shop.field.domain'), 'width' => '14rem',
         'render' => fn ($s) => $s->domains->first()?->host ?? '—'],
        ['key' => 'warehouses', 'label' => __('commerce::shop.field.warehouses'), 'numeric' => true, 'width' => '7rem',
         'render' => fn ($s) => (string) $s->warehouses_count],
        ['key' => 'products', 'label' => __('commerce::shop.field.products'), 'numeric' => true, 'width' => '7rem',
         'render' => fn ($s) => (string) $s->products_count],
        ['key' => 'status', 'label' => __('commerce::shop.field.status'), 'width' => '7rem',
         'render' => fn ($s) => new \Illuminate\Support\HtmlString('<span class="rounded-full px-2 py-0.5 text-xs font-semibold '.$tone[$s->status->value].'">'
             .e(__('commerce::shop.status.'.$s->status->value)).'</span>')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::menu.shops') }}</x-slot:title>

    {{-- ⭐ নতুন ক্রেতা অর্ডার দিতে পারবেন না — gateway নেই আর শুরুর সীমা 0 ([[NewBuyerReadiness]], CO 20 Dec 2026) --}}
    @if (app(\App\Modules\Commerce\Services\NewBuyerReadiness::class)->newBuyersCannotOrder())
        <p role="status" data-shop-new-buyers-blocked class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('commerce::shop.new_buyers_blocked') }}</p>
    @endif
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('commerce::menu.shops')"
                :count="trans_choice('commerce::shop.count', $shops->total(), ['count' => $shops->total()])"
                :columns="$columns"
                :search-placeholder="__('commerce::shop.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'code', 'newest'])"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('commerce.shop.manage')
                        {{-- ⭐ D3 — অনলাইন পেমেন্ট গেটওয়ে (SSLCommerz, bKash) --}}
                        <x-ui.button tone="secondary" icon="card" :href="route('commerce.gateway.index')">
                            {{ __('commerce::payment.gateways') }}
                        </x-ui.button>
                        {{-- ⭐ D4 — কুরিয়ার (Pathao, Steadfast, RedX) আর ডেলিভারির জোন --}}
                        <x-ui.button tone="secondary" icon="truck" :href="route('commerce.courier.index')">
                            {{ __('commerce::shipment.couriers') }}
                        </x-ui.button>
                        <x-ui.button tone="primary" icon="plus" :href="route('commerce.shop.create')">
                            {{ __('commerce::shop.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :view-url="fn ($s) => route('commerce.shop.edit', $s)"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('commerce::shop.none')"
            :rows="$shops"
            :columns="$columns" />

        <x-ui.list-totals :rows="$shops" :columns="$columns" />
        <x-ui.pager :rows="$shops" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
