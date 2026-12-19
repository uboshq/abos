{{-- One brand ([[BrandController]]) - the web address is checked against the public door's own rule --}}
@php
    $b = $brand;
    $title = $b->exists ? $b->name_en : __('beauty::master.brands.new');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>
    <x-ui.page-header :title="$title" :subtitle="__('beauty::master.brands.form_lead')" />

    <form method="POST" data-brand-form action="{{ $b->exists ? route('beauty.brand.update', $b->public_id) : route('beauty.brand.store') }}">
        @csrf
        @if ($b->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.field name="name_en" :label="__('beauty::master.brands.name')" :value="old('name_en', $b->name_en)" required />
                <x-ui.field name="name_bn" :label="__('beauty::master.brands.name_bn')" :value="old('name_bn', $b->name_bn)" />
                <x-ui.field name="booking_slug" :label="__('beauty::master.brands.address')" :value="old('booking_slug', $b->booking_slug)" required
                    :hint="__('beauty::master.brands.slug_hint', ['url' => url('/book').'/…'])" />
                <x-ui.field name="accent" :label="__('beauty::master.brands.accent')" :value="old('accent', $b->accent)" :placeholder="__('beauty::master.brands.accent_example')"
                    :hint="__('beauty::master.brands.accent_hint')" />
            </div>
            <label class="mt-3 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                <input type="checkbox" name="active" value="1" class="size-4" @checked(old('active', $b->active))> {{ __('beauty::master.brands.active') }}
            </label>
        </section>
        <x-ui.form-actions :cancel="route('beauty.brand.index')" />
    </form>
</x-layouts.app>
