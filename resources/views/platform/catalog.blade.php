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

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-catalog-stats>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['brands'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_brands') }}</span></div>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['models'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_models') }} · {{ $stats['items'] }} {{ __('platform.catalog_items') }}</span></div>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['shops'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_shops') }}</span></div>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['drafts'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_drafts') }}</span></div>
    </div>

    {{-- ⭐ এক-লাইনের বার — খোঁজা · ছাঁকনি (অবস্থা, ব্র্যান্ড, শ্রেণি) · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $catalogColumns = [
            ['key' => 'model', 'label' => __('platform.catalog_col_model'), 'render' => fn ($m) => new \Illuminate\Support\HtmlString(
                '<a href="'.e(route('platform.catalog.edit', $m)).'" class="font-medium text-(--color-link) hover:underline">'.e($m->fullName()).'</a><span class="block text-xs text-(--color-ink-muted)">'.e($m->category->name()).'</span>')],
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
        <div class="mb-2 flex flex-wrap items-end gap-3">
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.catalog_note') }}</p>
            @if ($canEdit)<x-ui.button class="ms-auto" tone="primary" icon="plus" :href="route('platform.catalog.create')">{{ __('platform.catalog_new_model') }}</x-ui.button>@endif
        </div>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest', 'oldest'])" :facets="$filters" :columns="$catalogColumns" />
            </form>
            <x-ui.table :rows="$models" :columns="$catalogColumns" :empty="__('platform.dash.none')"
                        :row-menu="fn ($m) => $canEdit && $m->status === 'draft' ? view('platform._catalog-publish', ['m' => $m]) : ''" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$models" /></div>
        <x-ui.list-totals :rows="$models" :columns="$catalogColumns" />
    </section>
    @include('platform._audit', ['actions' => ['catalog']])
</x-layouts.app>
