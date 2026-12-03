{{-- ⭐ দোকান — নতুন বা বদল (সেলস ইন্টেলিজেন্স ধাপ ২, মালিক "ok", ১ ডিসেম্বর ২০২৬); রুট একই ডিস্ট্রিবিউটরের হতে হবে --}}
@php $isNew = ! $outlet->exists; @endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('sales_intel::action.new_outlet') : $outlet->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('sales_intel::action.new_outlet') : $outlet->code.' · '.$outlet->name" />
    </x-slot:header>

    <form method="POST" action="{{ $isNew ? route('sales_intel.outlets.store') : route('sales_intel.outlets.update', $outlet) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="code" spellcheck="false" autocomplete="off" :label="__('sales_intel::field.code')" :value="old('code', $outlet->code)" required />
                <x-ui.field name="name" :label="__('sales_intel::field.name')" :value="old('name', $outlet->name)" required />
                <x-ui.field name="keeper_name" :label="__('sales_intel::field.keeper_name')" :value="old('keeper_name', $outlet->keeper_name)" />
                <x-ui.field name="phone" type="tel" :label="__('sales_intel::field.phone')" :value="old('phone', $outlet->phone)" />
                <x-ui.select name="kind" :label="__('sales_intel::field.kind')" :options="\App\Modules\SalesIntel\Http\Controllers\OutletController::kinds()"
                             :selected="old('kind', $outlet->kind)" required />
                <x-ui.select name="distributor_id" :label="__('sales_intel::field.distributor')" :options="$distributors"
                             :selected="old('distributor_id', $outlet->distributor_id)" placeholder="—" required />
                <x-ui.select name="route_id" :label="__('sales_intel::field.route')" :options="$routes"
                             :selected="old('route_id', $outlet->route_id)" placeholder="—" />
                <x-ui.field name="route_sequence" type="number" numeric :label="__('sales_intel::field.route_sequence')" :value="old('route_sequence', $outlet->route_sequence)" />
                <x-ui.field name="address" :label="__('sales_intel::field.address')" :value="old('address', $outlet->address)" />
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $outlet->is_active ?? true))>
                {{ __('sales_intel::message.active') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.outlets.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
