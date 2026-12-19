{{-- ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ ([[ShopPauseController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $state = fn ($p) => $p->is_active ? __('commerce::shop_pause.active') : __('commerce::shop_pause.ended');
    $columns = [
        ['key' => 'shop', 'label' => __('commerce::shop_pause.col.shop'), 'width' => '7rem', 'render' => fn ($p) => $p->storefront?->code],
        ['key' => 'starts_at', 'label' => __('commerce::shop_pause.col.from'), 'width' => '10rem', 'render' => fn ($p) => $p->starts_at->format('d M Y H:i')],
        ['key' => 'ends_at', 'label' => __('commerce::shop_pause.col.until'), 'width' => '10rem', 'render' => fn ($p) => $p->ends_at?->format('d M Y H:i') ?? __('commerce::shop_pause.until_stopped')],
        ['key' => 'message', 'label' => __('commerce::shop_pause.col.message'), 'width' => '18rem', 'wrap' => true, 'render' => fn ($p) => $p->message()],
        ['key' => 'is_active', 'label' => __('commerce::shop_pause.col.state'), 'width' => '7rem', 'render' => $state],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($p) => CommerceRowMenu::menu((string) $p->storefront?->code.' · '.$p->starts_at->format('d M Y'), $state($p), null, null, [
        $canManage && $p->is_active ? ['label' => __('commerce::shop_pause.stop'), 'icon' => 'x', 'tone' => 'danger', 'url' => route('commerce.shop_pause.destroy', $p), 'method' => 'delete'] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::shop_pause.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::shop_pause.intro') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::shop_pause.title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::shop_pause.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage && $shops->isNotEmpty())
            <section data-boxed aria-labelledby="pause-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="pause-form-h" class="font-semibold">{{ __('commerce::shop_pause.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.shop_pause.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.select name="storefront_id" :label="__('commerce::shop_pause.col.shop')" :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                                 :selected="old('storefront_id')" required />
                    <x-ui.field name="starts_at" type="datetime-local" :label="__('commerce::shop_pause.col.from')" :value="old('starts_at')" :hint="__('commerce::shop_pause.from_hint')" />
                    <x-ui.field name="ends_at" type="datetime-local" :label="__('commerce::shop_pause.col.until')" :value="old('ends_at')" :hint="__('commerce::shop_pause.until_hint')" />
                    <x-ui.field name="message_en" :label="__('commerce::shop_pause.field.message_en')" :value="old('message_en')" maxlength="300" required />
                    <x-ui.field name="message_bn" :label="__('commerce::shop_pause.field.message_bn')" :value="old('message_bn')" maxlength="300" />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::shop_pause.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
