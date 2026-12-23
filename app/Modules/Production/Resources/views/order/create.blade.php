{{-- ⭐ নতুন উৎপাদন আদেশ — কোন BOM, কোন গুদাম, কত, কবে। নম্বর (PRD) সংরক্ষণে বসে; আদেশ শুরু হয় "পরিকল্পিত" অবস্থায় --}}
@php
    $bomOptions = $boms->mapWithKeys(function ($bom) {
        return [$bom->id => $bom->nameWithPoint()];
    })->all();

    $warehouseOptions = $warehouses->mapWithKeys(function ($warehouse) {
        return [$warehouse->id => $warehouse->name()];
    })->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header :title="__('production::action.new_order')" :subtitle="__('production::message.order_subtitle')" />
    </x-slot:header>

    <x-ui.errors />

    @if ($boms->isEmpty())
        <p role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">
            {{ __('production::message.no_usable_bom') }}
            @can('production.bom.manage')
                <a href="{{ route('production.bom.create') }}" class="underline">{{ __('production::action.new_bom') }}</a>
            @endcan
        </p>
    @endif

    <form method="POST" action="{{ route('production.order.store') }}">
        @csrf

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.select name="bom_id" :label="__('production::field.bom')" :options="$bomOptions"
                             :selected="old('bom_id', $chosenBom)" placeholder="—" required />

                <x-ui.select name="warehouse_id" :label="__('production::field.warehouse')" :options="$warehouseOptions"
                             :selected="old('warehouse_id', $warehouses->first()?->id)" required />

                <x-ui.field name="planned_qty" :label="__('production::field.planned_qty')" type="number" numeric step="0.0001" min="0.0001"
                            :value="old('planned_qty')" required />

                <x-ui.field name="planned_on" :label="__('production::field.planned_on')" type="date"
                            :value="old('planned_on', now()->toDateString())" />

                {{-- ⛔ ফাঁকা = কোম্পানির সেটিং; পরিকল্পনার ওপরে এর বেশি মাল তোলা যায় না --}}
                <x-ui.field name="over_receipt_percent" :label="__('production::field.over_receipt_percent')" type="number" numeric step="1" min="0"
                            :max="\App\Modules\Production\Services\ProductionOrders::OVER_RECEIPT_MAX" :placeholder="$overReceiptDefault"
                            :value="old('over_receipt_percent')" />

                <div class="sm:col-span-2 lg:col-span-4">
                    <x-ui.field name="note" :label="__('production::field.note')" :value="old('note')" maxlength="300" />
                </div>
            </div>
        </section>

        <x-ui.form-actions :cancel="route('production.order.index')" />
    </form>
</x-layouts.app>
