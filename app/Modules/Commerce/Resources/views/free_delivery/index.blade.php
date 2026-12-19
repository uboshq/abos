{{-- ⭐ ফ্রি ডেলিভারির নিয়ম ([[FreeDeliveryController]]) — নতুন নিয়ম সইয়ে যায়, সই না হওয়া পর্যন্ত চালু নয় --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $canManage = auth()->user()?->can('commerce.free_delivery.manage') ?? false;
    $columns = [
        // ⓘ সর্বমোট = কয়টা সারি (পুরো ছাঁকা তালিকা) — দাম/সীমার যোগ অর্থহীন, তাই টাকার ঘরে কিছু নয়
        ['key' => 'code', 'label' => __('commerce::free_delivery.doc'), 'total' => 'shown', 'width' => '9rem', 'render' => fn ($r) => $r->code()],
        ['key' => 'shop', 'label' => __('commerce::free_delivery.shop'), 'width' => '7rem', 'render' => fn ($r) => $r->storefront?->code],
        ['key' => 'min_goods', 'label' => __('commerce::free_delivery.min_goods'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($r) => \App\Core\Support\Money::format((string) $r->min_goods, 2)],
        ['key' => 'status', 'label' => __('commerce::free_delivery.state'), 'width' => '9rem', 'render' => fn ($r) => __('commerce::free_delivery.status.'.$r->status)],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($r) => CommerceRowMenu::menu($r->code(), __('commerce::free_delivery.status.'.$r->status), null, $r->code(), [
        $canManage && in_array($r->status, ['draft', 'pending', 'approved'], true)
            ? ['label' => __('commerce::free_delivery.stop'), 'icon' => 'x', 'tone' => 'danger', 'url' => route('commerce.free_delivery.stop', $r), 'method' => 'post', 'confirm' => __('commerce::free_delivery.stop')] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::free_delivery.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::free_delivery.intro') }}</p>

        @if ($canManage && $shops->isNotEmpty())
            <form method="POST" action="{{ route('commerce.free_delivery.store') }}" data-boxed data-free-delivery-form
                  class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <x-ui.select name="storefront_id" :label="__('commerce::free_delivery.shop')" required :selected="old('storefront_id')"
                             :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()" />
                <x-ui.field name="min_goods" type="number" min="1" step="any" :label="__('commerce::free_delivery.min_goods')" :value="old('min_goods')" required />
                <x-ui.button type="submit" tone="primary">{{ __('commerce::free_delivery.send') }}</x-ui.button>
            </form>
        @endif

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::free_delivery.title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :grand="['code' => __('core.list.rows', ['count' => $rows->total()])]" :row-menu="$rowMenu" :empty="__('commerce::free_delivery.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :row-attributes="fn ($r) => ['data-rule' => $r->status]" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
