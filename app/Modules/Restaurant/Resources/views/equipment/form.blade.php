{{-- ⭐ যন্ত্রপাতি — লেখা/বদলানো ([[EquipmentController]]) --}}
@php($statuses = collect(\App\Modules\Restaurant\Models\Equipment::STATUSES)->mapWithKeys(fn ($s) => [$s => __('restaurant::screen.eq_status.'.$s)])->all())
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $item->exists ? $item->name : __('restaurant::screen.eq_new') }}</x-slot:title>
    <x-ui.page-header :title="$item->exists ? $item->name : __('restaurant::screen.eq_new')" />

    <form method="POST" action="{{ $item->exists ? route('restaurant.equipment.update', ['equipment' => $item->id]) : route('restaurant.equipment.store') }}">
        @csrf
        @if ($item->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="name" :label="__('restaurant::screen.name')" :value="old('name', $item->name)" required />
                <x-ui.field name="code" :label="__('restaurant::screen.code')" :value="old('code', $item->code)" />
                <x-ui.field name="location" :label="__('restaurant::screen.location')" :value="old('location', $item->location)" />
                <x-ui.select name="branch_id" :label="__('restaurant::screen.branch')" :options="$branches" :selected="old('branch_id', $item->branch_id)" placeholder="—" />
                <x-ui.select name="status" :label="__('restaurant::screen.status')" :options="$statuses" :selected="old('status', $item->status)" />
                <x-ui.field name="service_every_days" type="number" numeric :label="__('restaurant::screen.eq_every')" :value="old('service_every_days', $item->service_every_days)" />
                <x-ui.field name="bought_on" type="date" :label="__('restaurant::screen.eq_bought_on')" :value="old('bought_on', $item->bought_on?->toDateString())" />
                <x-ui.field name="last_serviced_on" type="date" :label="__('restaurant::screen.eq_last')" :value="old('last_serviced_on', $item->last_serviced_on?->toDateString())" />
                <x-ui.field name="note" :label="__('restaurant::screen.note')" :value="old('note', $item->note)" />
            </div>
        </section>
        <x-ui.form-actions :cancel="route('restaurant.equipment.index')" />
    </form>
</x-layouts.app>
