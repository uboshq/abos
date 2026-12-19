{{--
    ⭐ টেবিল ও মেঝে (মালিক, ১৭ ডিসেম্বর ২০২৬; [[TableController]], [[FloorBoard]])।
    উপরে: এলাকা ধরে মেঝের ছবি (এখনকার অবস্থা, "পরিষ্কার হলো") । নিচে: টেবিল সাজানোর ছক।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
--}}
@php($tones = \App\Modules\Restaurant\Services\FloorBoard::TONES)
@php
    // ⓘ টেবিল সাজানোর ঘর সারির ভেতরেই — প্রতিটা সারির নিজের ফর্ম (`tbl-{id}`); লেবেল পর্দায় কলামের মাথা
    $cell = fn (string $which) => fn ($t) => view('restaurant::tables._cell', ['t' => $t, 'which' => $which, 'shapes' => $shapes]);
    $columns = [
        ['key' => 'code', 'label' => __('restaurant::tables.code'), 'width' => '7rem', 'render' => $cell('code')],
        ['key' => 'area', 'label' => __('restaurant::tables.area'), 'width' => '9rem', 'render' => $cell('area')],
        ['key' => 'seats', 'label' => __('restaurant::tables.seats'), 'width' => '6rem', 'render' => $cell('seats')],
        ['key' => 'shape', 'label' => __('restaurant::tables.shape'), 'width' => '9rem', 'render' => $cell('shape')],
        ['key' => 'sort', 'label' => __('restaurant::tables.sort'), 'width' => '6rem', 'render' => $cell('sort')],
        ['key' => 'active', 'label' => __('restaurant::tables.active'), 'width' => '5rem', 'render' => $cell('active')],
        ['key' => 'save', 'label' => __('restaurant::tables.save'), 'width' => '6rem', 'render' => $cell('save')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.tables') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.tables')" :subtitle="__('restaurant::tables.lead')" />

    <div class="space-y-4" data-rest-tables>
        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @unless ($canManage)
            {{-- ⓘ শাখা বদল — যার সাজানোর চাবি নেই তার জন্যও (তালিকার প্যানেলটা কেবল সাজানোর লোকের) --}}
            <form method="GET" class="flex items-end gap-2">
                <x-ui.select name="branch" :label="__('restaurant::tables.branch')" :selected="$branchId" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()" />
                <x-ui.button type="submit">{{ __('restaurant::tables.show') }}</x-ui.button>
            </form>
        @endunless

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-floor>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.seats_total', ['tables' => $tables->where('is_active', true)->count(), 'seats' => $tables->where('is_active', true)->sum('seats')]) }}</p>
            @forelse ($tables->groupBy(fn ($t) => $t->area ?? '—') as $area => $group)
                <h2 class="mt-2 mb-2 text-sm font-semibold">{{ $area }}</h2>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($group as $t)
                        @php($state = $states[$t->id] ?? 'free')
                        <div class="rounded-(--radius-card) border border-(--color-border) p-3" data-floor-table="{{ $t->code }}" data-state="{{ $state }}">
                            <p class="text-lg font-bold">{{ $t->code }}</p>
                            <p class="text-xs text-(--color-ink-muted)">{{ $t->seats }} · {{ __('restaurant::tables.shape_'.$t->shape) }}</p>
                            <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                            @if ($state === 'cleaning')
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

        @if ($canManage)
            <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
            <div data-boxed data-table-editor class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <form id="list-form" method="GET" class="contents">
                    <x-ui.toolbar :title="__('restaurant::menu.tables')" :count="(string) $rows->total()" :columns="$columns" search :search-placeholder="__('restaurant::tables.code')"
                        :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['code', 'recent'])" :facets="$filters" />
                </form>
                @foreach ($rows as $t)
                    <form id="tbl-{{ $t->id }}" method="POST" action="{{ route('restaurant.table.update', $t->id) }}">@csrf @method('PUT')</form>
                @endforeach
                <x-ui.table :empty="__('restaurant::tables.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                            :row-attributes="fn ($t) => ['data-table-row' => $t->code]"
                            :row-menu="fn ($t) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::table($t, $states[$t->id] ?? 'free')])" />
                <x-ui.list-totals :rows="$rows" />
                <x-ui.pager :rows="$rows" />
            </div>
            </x-ui.filter-layout>

            <form method="POST" action="{{ route('restaurant.table.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-6" data-table-new>
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branchId }}">
                <x-ui.field id="new-code" name="code" required maxlength="20" :label="__('restaurant::tables.code')" />
                <x-ui.field id="new-area" name="area" maxlength="40" :label="__('restaurant::tables.area')" />
                <x-ui.field id="new-seats" name="seats" type="number" min="1" max="99" value="4" required numeric :label="__('restaurant::tables.seats')" />
                <x-ui.select id="new-shape" name="shape" :label="__('restaurant::tables.shape')" :options="collect($shapes)->mapWithKeys(fn ($s) => [$s => __('restaurant::tables.shape_'.$s)])->all()" />
                <x-ui.field id="new-sort" name="sort" type="number" min="0" max="9999" value="0" numeric :label="__('restaurant::tables.sort')" />
                <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('restaurant::tables.add') }}</x-ui.button></div>
            </form>
        @endif
    </div>
</x-layouts.app>
