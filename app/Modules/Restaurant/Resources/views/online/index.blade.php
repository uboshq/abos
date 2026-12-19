{{-- ⭐ অনলাইন অর্ডার সংযোগ ([[OnlineChannelController]]) — চ্যানেল, কমিশন, ৩০ দিনের বিক্রি --}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;

    $canEdit = auth()->user()?->can('restaurant.online.manage');
    $columns = [
        ['key' => 'name', 'label' => __('restaurant::screen.name'), 'width' => '12rem', 'render' => fn ($c) => $canEdit
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('restaurant.online.edit', ['channel' => $c->id])).'">'.e($c->name).'</a>')
            : $c->name],
        ['key' => 'kind', 'label' => __('restaurant::screen.on_kind'), 'width' => '9rem', 'render' => fn ($c) => __('restaurant::screen.on_kind_is.'.$c->kind)],
        ['key' => 'commission_pct', 'label' => __('restaurant::screen.on_commission'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($c) => rtrim(rtrim((string) $c->commission_pct, '0'), '.').'%'],
        ['key' => 'customer', 'label' => __('restaurant::screen.on_customer'), 'width' => '12rem', 'render' => fn ($c) => $c->customer?->name()],
        ['key' => 'bills', 'label' => __('restaurant::screen.on_bills'), 'width' => '5rem', 'align' => 'end', 'render' => fn ($c) => (string) ($sales[$c->customer_id]->bills ?? 0)],
        ['key' => 'amount', 'label' => __('restaurant::screen.on_sales_30'), 'width' => '9rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($c) => Money::format((string) ($sales[$c->customer_id]->amount ?? '0'))],
        ['key' => 'fee', 'label' => __('restaurant::screen.on_commission_est'), 'width' => '9rem', 'align' => 'end', 'total' => 'money',
            'render' => fn ($c) => Money::format(bcdiv(bcmul((string) ($sales[$c->customer_id]->amount ?? '0'), (string) $c->commission_pct, 4), '100', 2))],
        ['key' => 'prep_minutes', 'label' => __('restaurant::screen.on_prep'), 'width' => '7rem', 'align' => 'end'],
        ['key' => 'is_active', 'label' => __('restaurant::screen.on_active'), 'width' => '5rem', 'render' => fn ($c) => $c->is_active ? '✓' : '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.online_orders') }}</x-slot:title>
    @include('restaurant::partials.saved')

    <x-ui.page-header :title="__('restaurant::menu.online_orders')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
        <x-ui.toolbar :title="__('restaurant::menu.online_orders')" :count="(string) $channels->count()" :columns="$columns" search :search-placeholder="__('restaurant::screen.name')"
            :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['name', 'recent'])" :facets="$filters">
            <x-slot:actions>
                @if ($canEdit)
                    <x-ui.button tone="primary" icon="plus" :href="route('restaurant.online.create')">{{ __('restaurant::screen.on_new') }}</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.toolbar>
        </form>
        <p class="px-4 pb-2 text-xs text-(--color-ink-muted)">{{ __('restaurant::screen.on_hint') }}</p>
        <x-ui.table :empty="__('restaurant::screen.on_none')" :rows="$channels" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :grand="['amount' => Money::sumOf($channels, fn ($c) => (string) ($sales[$c->customer_id]->amount ?? '0')),
                'fee' => Money::sumOf($channels, fn ($c) => bcdiv(bcmul((string) ($sales[$c->customer_id]->amount ?? '0'), (string) $c->commission_pct, 4), '100', 2))]"
            :row-menu="fn ($c) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::channel($c)])" />
        <x-ui.list-totals :rows="$channels" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
