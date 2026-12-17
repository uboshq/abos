{{-- ⭐ ফার্মেসির ডাক্তার — নতুন বা বদল ([[DoctorController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $doctor->exists ? __('sales::doctor.edit') : __('sales::doctor.new') }}</x-slot:title>

    <x-ui.page-header :title="$doctor->exists ? __('sales::doctor.edit') : __('sales::doctor.new')" />

    <x-ui.errors />

    <form method="POST" action="{{ $doctor->exists ? route('sales.doctor.update', ['doctor' => $doctor->id]) : route('sales.doctor.store') }}" data-doctor-form>
        @csrf
        @if ($doctor->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="name" :label="__('sales::doctor.name')" :value="old('name', $doctor->name)" required maxlength="160" />
                <div class="sm:col-span-2"><x-ui.field name="designation" :label="__('sales::doctor.designation')" :hint="__('sales::doctor.designation_hint')" :value="old('designation', $doctor->designation)" maxlength="160" /></div>
                <x-ui.field name="specialty" :label="__('sales::doctor.specialty')" :value="old('specialty', $doctor->specialty)" maxlength="120" />
                <x-ui.field name="bmdc_no" :label="__('sales::doctor.bmdc_no')" :value="old('bmdc_no', $doctor->bmdc_no)" maxlength="30" />
                <x-ui.field name="phone" type="tel" :label="__('sales::doctor.phone')" :value="old('phone', $doctor->phone)" maxlength="30" />
                <div class="sm:col-span-3"><x-ui.field name="chamber" :label="__('sales::doctor.chamber')" :value="old('chamber', $doctor->chamber)" maxlength="200" /></div>
            </div>
            @if ($doctor->exists)
                <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $doctor->is_active)) class="size-4">
                    {{ __('sales::doctor.active') }}
                </label>
            @endif
        </section>

        <x-ui.form-actions :cancel="route('sales.doctor.index')" />
    </form>
</x-layouts.app>
