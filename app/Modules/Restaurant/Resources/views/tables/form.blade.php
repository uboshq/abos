{{--
    ⭐ একটা টেবিল — নতুন বা সম্পাদনা (CO, 19 ডিসেম্বর 2026: তালিকার ভেতরে বসানো ফর্ম আলাদা পাতায়; [[TableController]])।
    ⓘ "সংরক্ষণ করে আরেকটা" — একই শাখা আর এলাকায় পরের টেবিলের ফর্ম খোলে, তাই অনেক টেবিল একটানা যোগ হয়।
--}}
@php
    $t = $table;
    $back = route('restaurant.table.index', ['branch' => $t->branch_id]);
    $title = $t->exists ? __('restaurant::tables.edit_title', ['code' => $t->code]) : __('restaurant::tables.add');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>
    <x-slot:header>
        <x-ui.page-header :title="$title" :subtitle="__('restaurant::tables.form_lead')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('status'))
        <p class="mb-3 rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" data-table-form action="{{ $t->exists ? route('restaurant.table.update', $t->id) : route('restaurant.table.store') }}">
        @csrf
        @if ($t->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                @if ($t->exists)
                    <x-ui.field name="branch_shown" :label="__('restaurant::tables.branch')" :value="$t->branch?->name()" readonly />
                @else
                    <x-ui.select name="branch_id" :label="__('restaurant::tables.branch')" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()"
                        :selected="old('branch_id', $t->branch_id)" placeholder="—" required />
                @endif
                <x-ui.field name="code" :label="__('restaurant::tables.code')" :value="old('code', $t->code)" required maxlength="20" :hint="__('restaurant::tables.code_hint')" />
                <x-ui.field name="area" :label="__('restaurant::tables.area')" :value="old('area', $t->area)" maxlength="40" :hint="__('restaurant::tables.area_hint')" />
                <x-ui.field name="seats" type="number" numeric :label="__('restaurant::tables.seats')" :value="old('seats', $t->seats)" required min="1" max="99" />
                <x-ui.select name="shape" :label="__('restaurant::tables.shape')" :options="collect($shapes)->mapWithKeys(fn ($s) => [$s => __('restaurant::tables.shape_'.$s)])->all()"
                    :selected="old('shape', $t->shape)" required />
                <x-ui.field name="sort" type="number" numeric :label="__('restaurant::tables.sort')" :value="old('sort', $t->sort)" min="0" max="9999" :hint="__('restaurant::tables.sort_hint')" />
            </div>
            @if ($t->exists)
                <label class="mt-3 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $t->is_active))> {{ __('restaurant::tables.active') }}
                </label>
            @endif
        </section>
        <x-ui.form-actions :cancel="$back" :save="__('restaurant::tables.save')">
            @unless ($t->exists)
                <x-ui.button type="submit" name="again" value="1" icon="plus" data-save-again>{{ __('restaurant::tables.save_again') }}</x-ui.button>
            @endunless
        </x-ui.form-actions>
    </form>
</x-layouts.app>
