{{--
    ⭐ ভূগোল ও এলাকা — গাছের তালিকা (সেলস ইন্টেলিজেন্স ধাপ ২; নমুনা "এলাকা ও দল" পর্দা ১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ নামের ঘরে গভীরতা ধরে সরানো, ▸/▾ লিংক নিচটা বন্ধ/খোলে (`?closed=`); স্তর রঙিন চিপে; ডিস্ট্রিবিউটর নিচের সব টেরিটরি মিলিয়ে; সংখ্যার লিংক অন্তত ২৪px (axe target-size)।
    ⓘ পুরো মান-বার: খোঁজা, ছাঁকনি, সাজানো (গাছের ক্রম · কোড · নাম), দেখা, কলাম, নামানো; নিচের পট্টিতে স্তর ধরে গোনা।
--}}
@php
    $edit = fn ($u) => route('sales_intel.geography.edit', $u);
    $link = fn (string $url, string $text, string $extra = '') => '<a class="text-(--color-link) underline-offset-2 hover:underline'.($extra ? ' '.$extra : '').'" href="'.e($url).'">'.e($text).'</a>';
    $chip = [
        'division' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
        'region' => 'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)',
        'area' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'territory' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
    ];
    $toggle = function (int $id) use ($closed): string {
        $next = in_array($id, $closed, true) ? array_values(array_diff($closed, [$id])) : [...$closed, $id];

        return request()->fullUrlWithQuery(['closed' => $next === [] ? null : implode(',', $next), 'page' => null]);
    };
    $columns = [
        ['key' => 'code', 'label' => __('sales_intel::field.code'), 'width' => '8rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString($link($edit($r), $r->code, 'num font-semibold'))],
        ['key' => 'name', 'label' => __('sales_intel::field.name'), 'width' => '22rem',
         'render' => function ($r) use ($treeView, $closed, $toggle, $link, $edit) {
             $u = $r;
             $lead = '';
             if ($treeView) {
                 $open = ! in_array($u->id, $closed, true);
                 $lead = $u->children_count > 0
                     ? '<a href="'.e($toggle($u->id)).'" data-geo-toggle class="inline-grid size-6 shrink-0 place-items-center rounded-(--radius-field) text-(--color-ink-muted) hover:bg-(--color-surface-hover)" aria-label="'.e(__($open ? 'sales_intel::geo.fold' : 'sales_intel::geo.unfold', ['name' => $u->name_bn])).'">'.($open ? '▾' : '▸').'</a>'
                     : '<span aria-hidden="true" class="inline-block h-px shrink-0 bg-(--color-border)" style="width: 1.5rem"></span>';
             }

             return new \Illuminate\Support\HtmlString('<span class="inline-flex items-center gap-1.5" style="padding-inline-start: '.($r->tree_depth * 22).'px">'.$lead.$link($edit($u), $u->name_bn, 'font-semibold').'</span>');
         }],
        ['key' => 'level', 'label' => __('sales_intel::geo.level'), 'width' => '7rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span class="rounded-full px-2 py-0.5 text-xs font-semibold '.$chip[$r->level].'">'.e(__('sales_intel::geo.level_'.$r->level)).'</span>')],
        ['key' => 'parent', 'label' => __('sales_intel::geo.parent'),
         'render' => fn ($r) => $r->parent ? new \Illuminate\Support\HtmlString($link($edit($r->parent), $r->parent->name_bn)) : '—'],
        ['key' => 'manager', 'label' => __('sales_intel::geo.manager'),
         'render' => fn ($r) => $r->manager?->name ?? '—'],
        ['key' => 'below', 'label' => __('sales_intel::geo.below'), 'width' => '8rem',
         'render' => function ($r) {
             $next = \App\Modules\SalesIntel\Models\GeoUnit::LEVELS[array_search($r->level, \App\Modules\SalesIntel\Models\GeoUnit::LEVELS, true) + 1] ?? null;

             return $next === null || $r->children_count === 0 ? '—'
                 : __('sales_intel::geo.below_count', ['count' => $r->children_count, 'level' => __('sales_intel::geo.level_'.$next)]);
         }],
        ['key' => 'distributors', 'label' => __('sales_intel::menu.distributors'), 'numeric' => true, 'width' => '8rem',
         'render' => fn ($r) => $r->tree_distributors > 0
             ? new \Illuminate\Support\HtmlString($link(route('sales_intel.distributors.index', $r->level === 'territory' ? ['territory' => $r->id] : []), (string) $r->tree_distributors, 'inline-flex min-w-6 justify-center px-2 py-1'))
             : '0'],
        ['key' => 'status', 'label' => __('sales_intel::field.status'), 'width' => '6rem',
         'render' => fn ($r) => $r->is_active ? __('sales_intel::message.active') : __('sales_intel::message.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.geography') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.geography')"
                :count="trans_choice('sales_intel::geo.count', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('sales_intel::geo.search')"
                :sort="['tree' => __('sales_intel::geo.sort_tree'), ...\App\Core\ListFilter\ListSort::labels(['code', 'name_az'])]"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('sales_intel.master.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.geography.create')">
                            {{ __('sales_intel::geo.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :view-url="$edit"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::geo.none')"
            :rows="$rows"
            :columns="$columns" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :totals="$levelCounts" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
