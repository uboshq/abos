{{-- ⭐ গ্যাপ ২১ — ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ ([[CodBlockController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $who = fn ($b) => trim(($b->customer?->code ?? '').' · '.($b->customer?->nameWithPoint() ?? ''), ' ·');
    $columns = [
        ['key' => 'customer', 'label' => __('commerce::cod_block.col.customer'), 'width' => '14rem', 'render' => $who],
        ['key' => 'reason', 'label' => __('commerce::cod_block.col.reason'), 'width' => '18rem', 'wrap' => true],
        ['key' => 'created_at', 'label' => __('commerce::cod_block.col.since'), 'width' => '8rem', 'render' => fn ($b) => $b->created_at?->format('d M Y')],
        ['key' => 'is_active', 'label' => __('commerce::cod_block.col.state'), 'width' => '8rem', 'render' => fn ($b) => $b->is_active ? __('commerce::cod_block.active') : __('commerce::cod_block.lifted_state')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($b) => CommerceRowMenu::menu($who($b), $b->is_active ? __('commerce::cod_block.active') : __('commerce::cod_block.lifted_state'), null, $b->customer?->code, [
        $canManage && $b->is_active ? ['label' => __('commerce::cod_block.lift'), 'icon' => 'check', 'url' => route('commerce.cod_block.destroy', $b), 'method' => 'delete'] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::cod_block.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::cod_block.intro') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::cod_block.title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::cod_block.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage)
            <section data-boxed aria-labelledby="cod-block-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="cod-block-form-h" class="font-semibold">{{ __('commerce::cod_block.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.cod_block.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.field name="customer_code" :label="__('commerce::cod_block.field.customer_code')" :value="old('customer_code')" maxlength="40" required />
                    <x-ui.field name="reason" :label="__('commerce::cod_block.col.reason')" :value="old('reason')" maxlength="300" :hint="__('commerce::cod_block.reason_hint')" required />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::cod_block.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
