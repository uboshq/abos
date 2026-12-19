{{-- ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল: অবস্থা, সময়, কতটা বিক্রি ([[FlashSaleController::index()]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $canManage = auth()->user()?->can('commerce.flash.manage') ?? false;
    $columns = [
        // ⓘ সর্বমোট = কয়টা সারি (পুরো ছাঁকা তালিকা) — দাম/সীমার যোগ অর্থহীন, তাই টাকার ঘরে কিছু নয়
        ['key' => 'name', 'label' => __('commerce::flash.name'), 'total' => 'shown', 'width' => '13rem', 'render' => fn ($s) => 'FS-'.$s->id.' · '.$s->name],
        ['key' => 'shop', 'label' => __('commerce::flash.shop'), 'width' => '7rem', 'render' => fn ($s) => $s->storefront?->code],
        ['key' => 'window', 'label' => __('commerce::flash.window'), 'width' => '14rem', 'render' => fn ($s) => $s->starts_at->format('d M H:i').' – '.$s->ends_at->format('d M H:i')],
        ['key' => 'goods', 'label' => __('commerce::flash.goods'), 'width' => '20rem', 'wrap' => true,
         'render' => fn ($s) => $s->lines->map(fn ($l) => ($l->product?->name_en ?? '#'.$l->product_id).' · '.Money::format($l->price, 2).' · '
             .__('commerce::flash.sold', ['sold' => Money::quantity($l->units_sold, 4), 'cap' => $l->units_cap === null ? '∞' : Money::quantity($l->units_cap, 4)]))->implode(' | ')],
        ['key' => 'phase', 'label' => __('commerce::flash.state'), 'width' => '8rem', 'render' => fn ($s) => __('commerce::flash.phase.'.$s->phase())],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($s) => CommerceRowMenu::menu('FS-'.$s->id.' · '.$s->name, __('commerce::flash.phase.'.$s->phase()), null, 'FS-'.$s->id, [
        $canManage && in_array($s->status, ['draft', 'rejected'], true) ? ['label' => __('commerce::flash.edit'), 'icon' => 'edit', 'url' => route('commerce.flash.edit', $s)] : null,
        $canManage && in_array($s->status, ['draft', 'pending', 'approved'], true) && $s->phase() !== 'ended'
            ? ['label' => __('commerce::flash.stop'), 'icon' => 'x', 'tone' => 'danger', 'url' => route('commerce.flash.stop', $s), 'method' => 'post', 'confirm' => __('commerce::flash.stop')] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::flash.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        @if ($canManage)
            <div><x-ui.button :href="route('commerce.flash.create')" tone="primary">{{ __('commerce::flash.new') }}</x-ui.button></div>
        @endif

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::flash.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :grand="['name' => __('core.list.rows', ['count' => $rows->total()])]" :row-menu="$rowMenu" :empty="__('commerce::flash.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
