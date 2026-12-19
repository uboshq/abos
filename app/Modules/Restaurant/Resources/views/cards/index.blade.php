{{--
    ⭐ মেনু ব্যবস্থাপনা — কার্ডের তালিকা (মালিক, 17 ডিসেম্বর 2026; [[MenuCardController]])।
    house rules (CO, 19 ডিসেম্বর 2026): ছাঁকনি, খোঁজা, সাজানো, সারির "অ্যাকশন" মেনু, পাতা; নতুন আর সম্পাদনা নিজের ফর্মে ([[cards/form]]),
    পদ কার্ডের নিজের পাতায় ([[cards/show]])। ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php
    use App\Core\Support\Ui;
    use Illuminate\Support\HtmlString;

    $hours = fn ($c) => $c->starts_at ? substr((string) $c->starts_at, 0, 5).'–'.substr((string) $c->ends_at, 0, 5) : __('restaurant::cards.all_day');
    $rowMenu = fn ($c) => view('restaurant::partials.row-menu', ['items' => array_values(array_filter([
        ['label' => __('restaurant::cards.open'), 'url' => route('restaurant.card.show', $c->id), 'icon' => 'eye'],
        $canManage ? ['label' => __('restaurant::cards.edit'), 'url' => route('restaurant.card.edit', $c->id), 'icon' => 'edit'] : null,
        $canManage ? ['label' => $c->is_active ? __('restaurant::cards.turn_off') : __('restaurant::cards.turn_on'), 'url' => route('restaurant.card.toggle', $c->id), 'method' => 'POST',
            'tone' => $c->is_active ? 'danger' : null, 'icon' => $c->is_active ? 'pause' : 'play'] : null,
    ]))]);
    $columns = [
        ['key' => 'code', 'label' => __('restaurant::cards.code'), 'width' => '7rem', 'render' => fn ($c) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" data-card-row="'.e($c->code).'" href="'.e(route('restaurant.card.show', $c->id)).'">'.e($c->code).'</a>')],
        ['key' => 'name', 'label' => __('restaurant::cards.name'), 'width' => '14rem', 'render' => fn ($c) => $c->name()],
        ['key' => 'branch_id', 'label' => __('restaurant::cards.branch'), 'width' => '10rem', 'render' => fn ($c) => $c->branch?->name() ?? __('restaurant::cards.all_branches')],
        ['key' => 'channel', 'label' => __('restaurant::cards.channel'), 'width' => '8rem', 'render' => fn ($c) => __('restaurant::cards.channel_'.$c->channel)],
        ['key' => 'days', 'label' => __('restaurant::cards.days'), 'width' => '12rem', 'render' => fn ($c) => collect(str_split((string) $c->days))->map(fn ($d) => __('restaurant::cards.day_'.$d))->implode(' ')],
        ['key' => 'hours', 'label' => __('restaurant::cards.hours'), 'width' => '8rem', 'render' => $hours],
        ['key' => 'items_count', 'label' => __('restaurant::cards.items'), 'width' => '6rem', 'align' => 'end'],
        ['key' => 'state', 'label' => __('restaurant::cards.state'), 'width' => '8rem', 'render' => fn ($c) => view('restaurant::partials.state-badge', in_array($c->id, $openNow, true)
            ? ['tone' => 'success', 'text' => __('restaurant::cards.open_now')]
            : ($c->is_active ? ['tone' => 'info', 'text' => __('restaurant::cards.active')] : ['tone' => 'draft', 'text' => __('restaurant::tables.not_in_use')]))],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.menu_cards') }}</x-slot:title>

    <div class="space-y-4" data-menu-cards>
        <x-ui.page-header :title="__('restaurant::menu.menu_cards')" :subtitle="__('restaurant::cards.lead')" />

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::cards.noun')">
        <div data-boxed data-card-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.menu_cards')" :count="(string) $rows->total()" :columns="$columns"
                    :search-placeholder="__('restaurant::cards.search')" :sort="$sortOptions" :facets="$filters" view>
                    <x-slot:actions>
                        @if ($canManage)
                            <x-ui.button tone="primary" icon="plus" :href="route('restaurant.card.create')" data-card-new>{{ __('restaurant::cards.add') }}</x-ui.button>
                        @endif
                    </x-slot:actions>
                </x-ui.toolbar>
            </form>
            <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('restaurant::cards.none')" :rows="$rows" :compact="Ui::compact()" :columns="$columns"
                :row-menu="$rowMenu" />
            <x-ui.list-totals :rows="$rows" :columns="$columns" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
