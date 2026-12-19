{{-- ⭐ বিউটি B1 — একটা চেয়ার/রুম/যন্ত্র ([[ResourceController]]) --}}
@php
    $r = $resource;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $r->exists ? $r->name : __('beauty::master.resource.new') }}</x-slot:title>
    <x-ui.page-header :title="$r->exists ? $r->name : __('beauty::master.resource.new')" />

    <form method="POST" data-resource-form action="{{ $r->exists ? route('beauty.resource.update', $r->public_id) : route('beauty.resource.store') }}">
        @csrf
        @if ($r->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <x-ui.field name="name" :label="__('beauty::master.resource.name')" :value="old('name', $r->name)" required />
                    @include('beauty::masters._dup', ['field' => 'name'])
                </div>
                <x-ui.select name="type_id" :label="__('beauty::master.resource.type')" :options="$types->mapWithKeys(fn ($t) => [$t->id => $t->name.' · '.__('beauty::master.kind.'.$t->kind)])->all()"
                    :selected="old('type_id', $r->type_id)" placeholder="—" required />
                <x-ui.select name="branch_id" :label="__('beauty::master.branch_word')" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()"
                    :selected="old('branch_id', $r->branch_id)" placeholder="—" required />
                <x-ui.field name="capacity" type="number" :label="__('beauty::master.resource.capacity')" :value="old('capacity', $r->capacity)" required
                    :hint="__('beauty::master.resource.capacity_hint')" />
                <x-ui.field name="out_of_service_until" type="datetime-local" :label="__('beauty::master.resource.out_until')"
                    :value="old('out_of_service_until', $r->out_of_service_until ? \Illuminate\Support\Carbon::parse((string) $r->out_of_service_until)->format('Y-m-d\TH:i') : null)" />
            </div>
            <label class="mt-3 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                <input type="checkbox" name="active" value="1" class="size-4" @checked(old('active', $r->active))> {{ __('beauty::master.service.active') }}
            </label>
        </section>
        <x-ui.form-actions :cancel="route('beauty.resource.index')" />
    </form>
</x-layouts.app>
