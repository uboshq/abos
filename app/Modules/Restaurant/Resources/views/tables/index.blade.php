{{--
    ⭐ টেবিল ও মেঝে (মালিক, 17 ডিসেম্বর 2026; [[TableController]], [[FloorBoard]])।
    উপরে: এলাকা ধরে মেঝের ছবি (এখনকার অবস্থা, "পরিষ্কার হলো")। নিচে: house rules-এর তালিকা (CO, 19 ডিসেম্বর 2026) —
    ছাঁকনি, খোঁজা, সাজানো, সারির "অ্যাকশন" মেনু, পাতা; নতুন আর সম্পাদনা নিজের ফর্মে ([[tables/form]])।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
--}}
@php
    use App\Core\Support\Ui;

    $tones = \App\Modules\Restaurant\Services\FloorBoard::TONES;
    $stateOf = fn ($t) => $states[$t->id] ?? ($t->is_active ? 'free' : 'off');
    $rowMenu = fn ($t) => view('restaurant::partials.row-menu', ['items' => array_values(array_filter([
        $canManage ? ['label' => __('restaurant::tables.edit'), 'url' => route('restaurant.table.edit', $t->id), 'icon' => 'edit'] : null,
        $canServe && $stateOf($t) === 'cleaning' ? ['label' => __('restaurant::tables.mark_cleaned'), 'url' => route('restaurant.table.cleaned', $t->id), 'method' => 'POST', 'icon' => 'check'] : null,
        $canManage ? ['label' => $t->is_active ? __('restaurant::tables.turn_off') : __('restaurant::tables.turn_on'), 'url' => route('restaurant.table.toggle', $t->id), 'method' => 'POST',
            'tone' => $t->is_active ? 'danger' : null, 'icon' => $t->is_active ? 'pause' : 'play'] : null,
    ]))]);
    $columns = [
        ['key' => 'code', 'label' => __('restaurant::tables.code'), 'width' => '7rem', 'render' => fn ($t) => $canManage
            ? new \Illuminate\Support\HtmlString('<a class="font-medium text-(--color-link) hover:underline" data-table-row="'.e($t->code).'" href="'.e(route('restaurant.table.edit', $t->id)).'">'.e($t->code).'</a>')
            : new \Illuminate\Support\HtmlString('<span class="font-medium" data-table-row="'.e($t->code).'">'.e($t->code).'</span>')],
        ['key' => 'area', 'label' => __('restaurant::tables.area'), 'width' => '10rem', 'render' => fn ($t) => $t->area ?? '—'],
        ['key' => 'seats', 'label' => __('restaurant::tables.seats'), 'width' => '6rem', 'align' => 'end'],
        ['key' => 'shape', 'label' => __('restaurant::tables.shape'), 'width' => '8rem', 'render' => fn ($t) => __('restaurant::tables.shape_'.$t->shape)],
        ['key' => 'sort', 'label' => __('restaurant::tables.sort'), 'width' => '5rem', 'align' => 'end'],
        ['key' => 'state', 'label' => __('restaurant::tables.state'), 'width' => '8rem', 'render' => fn ($t) => view('restaurant::partials.state-badge', [
            'tone' => $tones[$stateOf($t)] ?? 'draft', 'text' => __('restaurant::tables.state_'.$stateOf($t))])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.tables') }}</x-slot:title>

    <div class="space-y-4" data-rest-tables>
        <x-ui.page-header :title="__('restaurant::menu.tables')" :subtitle="__('restaurant::tables.lead')" />

        <form method="GET" class="flex flex-wrap items-end gap-2" data-branch-pick>
            <x-ui.select name="branch" :label="__('restaurant::tables.branch')" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()" :selected="$branchId" />
            <x-ui.button type="submit">{{ __('restaurant::tables.show') }}</x-ui.button>
        </form>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-floor>
            <h2 class="mb-1 text-sm font-semibold">{{ __('restaurant::tables.floor') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.seats_total', ['tables' => $floorTables->where('is_active', true)->count(), 'seats' => $floorTables->where('is_active', true)->sum('seats')]) }}</p>
            @forelse ($floorTables->where('is_active', true)->groupBy(fn ($t) => $t->area ?? '—') as $area => $group)
                <h3 class="mt-2 mb-2 text-sm font-semibold">{{ $area }}</h3>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($group as $t)
                        @php($state = $states[$t->id] ?? 'free')
                        <div class="rounded-(--radius-card) border border-(--color-border) p-3" data-floor-table="{{ $t->code }}" data-state="{{ $state }}">
                            <p class="text-lg font-bold">{{ $t->code }}</p>
                            <p class="text-xs text-(--color-ink-muted)">{{ $t->seats }} · {{ __('restaurant::tables.shape_'.$t->shape) }}</p>
                            <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                            @if ($state === 'cleaning' && $canServe)
                                <form method="POST" action="{{ route('restaurant.table.cleaned', $t->id) }}" class="mt-2">
                                    @csrf
                                    <x-ui.button type="submit">{{ __('restaurant::tables.mark_cleaned') }}</x-ui.button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.none') }}</p>
            @endforelse
        </section>

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::tables.noun')">
        <div data-boxed data-table-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <input type="hidden" name="branch" value="{{ $branchId }}">
                <x-ui.toolbar :title="__('restaurant::tables.list_title')" :count="(string) $rows->total()" :columns="$columns"
                    :search-placeholder="__('restaurant::tables.search')" :sort="$sortOptions" :facets="$filters" view>
                    <x-slot:actions>
                        @if ($canManage)
                            <x-ui.button tone="primary" icon="plus" :href="route('restaurant.table.create', ['branch' => $branchId])" data-table-new>{{ __('restaurant::tables.add') }}</x-ui.button>
                        @endif
                    </x-slot:actions>
                </x-ui.toolbar>
            </form>
            <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('restaurant::tables.none')" :rows="$rows" :compact="Ui::compact()" :columns="$columns"
                :row-menu="$rowMenu" />
            <x-ui.list-totals :rows="$rows" :columns="$columns" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
