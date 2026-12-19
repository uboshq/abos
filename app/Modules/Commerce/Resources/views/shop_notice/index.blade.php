{{-- ⭐ গ্যাপ ২৩ — দোকানের ঘোষণার পট্টি ([[ShopNoticeController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $state = fn ($n) => $n->is_active ? __('commerce::shop_notice.active') : __('commerce::shop_notice.ended');
    $columns = [
        ['key' => 'shop', 'label' => __('commerce::shop_notice.col.shop'), 'width' => '7rem', 'render' => fn ($n) => $n->storefront?->code],
        ['key' => 'text', 'label' => __('commerce::shop_notice.col.text'), 'width' => '20rem', 'wrap' => true,
         'render' => fn ($n) => new HtmlString(e($n->text()).($n->link_url ? ' <span class="block text-xs text-(--color-ink-muted)">'.e($n->link_url).'</span>' : ''))],
        ['key' => 'starts_at', 'label' => __('commerce::shop_notice.col.from'), 'width' => '10rem', 'render' => fn ($n) => $n->starts_at->format('d M Y H:i')],
        ['key' => 'ends_at', 'label' => __('commerce::shop_notice.col.until'), 'width' => '10rem', 'render' => fn ($n) => $n->ends_at?->format('d M Y H:i') ?? __('commerce::shop_notice.until_stopped')],
        ['key' => 'is_active', 'label' => __('commerce::shop_notice.col.state'), 'width' => '7rem', 'render' => $state],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($n) => CommerceRowMenu::menu((string) $n->storefront?->code.' · '.$n->starts_at->format('d M Y'), $state($n), null, null, [
        $canManage && $n->is_active ? ['label' => __('commerce::shop_notice.stop'), 'icon' => 'x', 'tone' => 'danger', 'url' => route('commerce.shop_notice.destroy', $n), 'method' => 'delete'] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::shop_notice.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::shop_notice.intro') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::shop_notice.title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::shop_notice.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage && $shops->isNotEmpty())
            <section data-boxed aria-labelledby="notice-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="notice-form-h" class="font-semibold">{{ __('commerce::shop_notice.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.shop_notice.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.select name="storefront_id" :label="__('commerce::shop_notice.col.shop')" :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                                 :selected="old('storefront_id')" required />
                    <x-ui.field name="text_en" :label="__('commerce::shop_notice.field.text_en')" :value="old('text_en')" maxlength="200" required />
                    <x-ui.field name="text_bn" :label="__('commerce::shop_notice.field.text_bn')" :value="old('text_bn')" maxlength="200" />
                    <x-ui.field name="starts_at" type="datetime-local" :label="__('commerce::shop_notice.col.from')" :value="old('starts_at')" :hint="__('commerce::shop_notice.from_hint')" />
                    <x-ui.field name="ends_at" type="datetime-local" :label="__('commerce::shop_notice.col.until')" :value="old('ends_at')" :hint="__('commerce::shop_notice.until_hint')" />
                    <x-ui.field name="link_url" type="url" :label="__('commerce::shop_notice.field.link_url')" :value="old('link_url')" maxlength="500" :hint="__('commerce::shop_notice.link_hint')" />
                    <x-ui.select name="tone" :label="__('commerce::shop_notice.field.tone')" :options="collect(\App\Modules\Commerce\Models\ShopNotice::TONES)->mapWithKeys(fn ($t) => [$t => __('commerce::shop_notice.tone.'.$t)])->all()"
                                 :selected="old('tone', 'info')" required />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::shop_notice.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
