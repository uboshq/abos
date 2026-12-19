{{-- ⭐ গ্যাপ ১৫ — দোকানের খোঁজের সমার্থক শব্দ ([[SearchWordController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $columns = [
        ['key' => 'shop', 'label' => __('commerce::search_words.col.shop'), 'width' => '8rem', 'render' => fn ($w) => $w->storefront?->code],
        ['key' => 'words', 'label' => __('commerce::search_words.col.words'), 'width' => '24rem', 'wrap' => true],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($w) => CommerceRowMenu::menu((string) $w->storefront?->code, '', null, null, [
        $canManage ? ['label' => __('commerce::search_words.stop'), 'icon' => 'trash', 'tone' => 'danger', 'url' => route('commerce.search_word.destroy', $w), 'method' => 'delete'] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::search_words.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::search_words.intro') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::search_words.title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::search_words.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage && $shops->isNotEmpty())
            <section data-boxed aria-labelledby="words-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="words-form-h" class="font-semibold">{{ __('commerce::search_words.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.search_word.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.select name="storefront_id" :label="__('commerce::search_words.col.shop')" :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                                 :selected="old('storefront_id')" required />
                    <x-ui.field name="words" :label="__('commerce::search_words.col.words')" :value="old('words')" maxlength="500" required
                                :hint="__('commerce::search_words.hint')" />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::search_words.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
