{{-- ⭐ প্ল্যাটফর্ম › রেডিমেড ক্যাটালগ — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ৫ ওকে): চার সংখ্যা, মডেলের তালিকা, খসড়া আগে। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
    $field = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm';
    $canEdit = auth()->user()->can('platform.catalog');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.catalog') }}</x-slot:title>
    @include('platform._nav')

    {{-- ⭐ চার সংখ্যা এক চিকন লাইনে (মালিক, ১৬ ডিসেম্বর ২০২৬: "একদম চিকন করে দিবা … এক লাইনে") --}}
    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm" data-catalog-stats data-figures>
        @foreach ([[$stats['brands'], __('platform.catalog_brands')], [$stats['models'], __('platform.catalog_models')], [$stats['items'], __('platform.catalog_items')], [$stats['shops'], __('platform.catalog_shops')], [$stats['drafts'], __('platform.catalog_drafts')]] as [$n, $label])
            <span class="inline-flex items-center gap-1.5 rounded-full border border-(--color-border) bg-(--color-surface-card) px-3 py-1"><b class="tabular-nums">{{ $n }}</b><span class="text-(--color-ink-muted)">{{ $label }}</span></span>
        @endforeach
    </div>

    {{-- ⭐ এক-লাইনের বার — খোঁজা · ছাঁকনি (অবস্থা, ব্র্যান্ড, শ্রেণি) · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $catalogColumns = [
            ['key' => 'model', 'label' => __('platform.catalog_col_model'), 'render' => fn ($m) => new \Illuminate\Support\HtmlString(
                '<a href="'.e(route('platform.catalog.edit', $m)).'" class="font-medium text-(--color-link) hover:underline">'.e($m->fullName()).'</a><span class="block text-xs text-(--color-ink-muted)">'.e($m->category->name()).'</span>')],
            // ⭐ ব্র্যান্ড, শ্রেণি (উপ-শ্রেণিসহ) আর দোকানের দল আলাদা কলামে (মালিক, ১৬ ডিসেম্বর ২০২৬)
            ['key' => 'brand', 'label' => __('platform.catalog_brand'), 'width' => '9rem', 'render' => fn ($m) => $m->brand?->name ?? '—'],
            ['key' => 'category', 'label' => __('platform.catalog_category'), 'width' => '12rem', 'render' => fn ($m) => $m->category?->path() ?? '—'],
            ['key' => 'group', 'label' => __('platform.cs.group'), 'width' => '10rem', 'render' => fn ($m) => $m->category?->group?->name() ?? '—'],
            ['key' => 'versions', 'label' => __('platform.catalog_col_versions'), 'render' => function ($m) {
                $versions = $m->versions->pluck('label')->filter();
                $colours = $m->versions->flatMap->colours->unique('label')->count();

                return new \Illuminate\Support\HtmlString(e($versions->isEmpty() ? '—' : $versions->implode(' · '))
                    .($colours > 0 ? '<span class="block text-xs text-(--color-ink-muted)">'.e(__('platform.catalog_colour_count', ['count' => $colours])).'</span>' : ''));
            }],
            ['key' => 'mrp', 'label' => __('platform.catalog_col_mrp'), 'numeric' => true,
                'render' => fn ($m) => ($mrps = $m->versions->pluck('mrp')->filter())->isNotEmpty() ? \App\Core\Support\Money::format((string) $mrps->min()) : '—'],
            ['key' => 'state', 'label' => __('platform.catalog_col_state'), 'width' => '8rem', 'render' => fn ($m) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render(
                '<x-ui.badge :tone="$t">{{ $l }}</x-ui.badge>', ['t' => $m->status === 'published' ? 'success' : 'info', 'l' => $m->status === 'published' ? __('platform.catalog_published') : __('platform.catalog_draft')]))],
            ['key' => 'shops', 'label' => __('platform.catalog_col_shops'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($m) => (int) ($shops[$m->id] ?? 0)],
        ];
    @endphp
    <section data-platform-catalog>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest', 'oldest'])" :facets="$filters" :columns="$catalogColumns">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.catalog') }}</h1></x-slot:start>
                    @if ($canEdit)
                        <x-slot:end><x-ui.button tone="secondary" icon="settings" :href="route('platform.catalog.setup')">{{ __('platform.cs.short') }}</x-ui.button><x-ui.button tone="primary" icon="plus" :href="route('platform.catalog.create')">{{ __('platform.catalog_new_model') }}</x-ui.button></x-slot:end>
                    @endif
                </x-ui.toolbar>
            </form>
            <x-ui.table :rows="$models" :columns="$catalogColumns" :empty="__('platform.dash.none')"
                        :row-menu="fn ($m) => $canEdit ? view('platform._row-post', ['items' => [
                            [__('platform.row.edit'), route('platform.catalog.edit', $m), 'edit', 'get'],
                            $m->status === 'draft' ? [__('platform.row.publish'), route('platform.catalog.publish', $m), 'check-circle'] : null,
                        ]]) : ''" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$models" /></div>
        <x-ui.list-totals :rows="$models" :columns="$catalogColumns" />
    </section>
    @include('platform._audit', ['actions' => ['catalog']])
</x-layouts.app>
