{{-- ⭐ S5 — দামের তালিকার এক সারি ([[PriceItemController]]) --}}
@php
    use App\Modules\Service\Models\JobCard;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.price_item') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.price_item')" :subtitle="__('service::field.price_hint')" />

    <form method="POST" action="{{ $item->exists ? route('service.price.update', ['item' => $item->id]) : route('service.price.store') }}">
        @csrf
        @if ($item->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.select name="device_type" :label="__('service::field.device_type')" :selected="old('device_type', $item->device_type)" placeholder="—"
                             :options="collect(JobCard::DEVICE_TYPES)->mapWithKeys(fn ($t) => [$t => __('service::field.device_type_is.'.$t)])->all()" />
                <x-ui.field name="brand" :label="__('service::field.brand')" :value="old('brand', $item->brand)" />
                <x-ui.field name="model" :label="__('service::field.model')" :value="old('model', $item->model)" :hint="__('service::field.model_blank_hint')" />
                <x-ui.field name="name" :label="__('service::field.price_name')" :value="old('name', $item->name)" required />
                <x-ui.field name="fault" :label="__('service::field.fault')" :value="old('fault', $item->fault)" />
                <x-ui.field name="labour_price" type="number" numeric :label="__('service::field.labour_price')" :value="old('labour_price', $item->labour_price)" required />
                <x-ui.field name="part_code" :label="__('service::field.part_code')" :value="old('part_code', $item->part?->code)" :hint="__('service::field.part_code_hint')" />
                <x-ui.field name="minutes" type="number" :label="__('service::field.std_minutes')" :value="old('minutes', $item->minutes)" />
                <x-ui.field name="commission" type="number" numeric :label="__('service::field.commission')" :value="old('commission', $item->commission)" :hint="__('service::field.commission_hint')" />
                <x-ui.field name="warranty_days" type="number" :label="__('service::field.repair_warranty_days')" :value="old('warranty_days', $item->warranty_days)" />
            </div>

            {{-- ⭐ ফাঁক ৯৪ — যন্ত্রাংশের কিট --}}
            <label for="kit" class="mt-3 block text-sm font-medium">{{ __('service::field.price_kit') }}</label>
            <textarea id="kit" name="kit" rows="3" data-price-kit class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('kit', $item->kitText()) }}</textarea>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.price_kit_hint') }}</p>
            @error('kit')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror

            <label for="steps" class="mt-3 block text-sm font-medium">{{ __('service::field.steps') }}</label>
            <textarea id="steps" name="steps" rows="5" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('steps', $item->steps) }}</textarea>

            <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active ?? true)) class="size-4 rounded-(--radius-field) border-(--color-border)">
                {{ __('service::field.active') }}
            </label>
        </section>

        <x-ui.form-actions :cancel="route('service.price.index')" />
    </form>
</x-layouts.app>
