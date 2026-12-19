{{--
    ⭐ একটা মেনু কার্ড — নতুন বা সম্পাদনা (CO, 19 ডিসেম্বর 2026: তালিকার ভেতরে বসানো ফর্ম আলাদা পাতায়; [[MenuCardController]])।
    ⓘ নতুন কার্ড সংরক্ষণ হলে তার নিজের পাতা খোলে — সেখানে পদের সারি যোগ হয় ([[cards/show]])।
--}}
@php
    $c = $card;
    $oldDays = old('days');
    $days = is_array($oldDays) ? array_map('strval', $oldDays) : str_split((string) $c->days);
    $title = $c->exists ? __('restaurant::cards.edit_title', ['code' => $c->code]) : __('restaurant::cards.add');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>
    <x-slot:header>
        <x-ui.page-header :title="$title" :subtitle="__('restaurant::cards.form_lead')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" data-card-form action="{{ $c->exists ? route('restaurant.card.update', $c->id) : route('restaurant.card.store') }}">
        @csrf
        @if ($c->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="code" :label="__('restaurant::cards.code')" :value="old('code', $c->code)" required maxlength="20" class="uppercase" />
                <x-ui.field name="name_bn" :label="__('restaurant::cards.name_bn')" :value="old('name_bn', $c->name_bn)" maxlength="80" />
                <x-ui.field name="name_en" :label="__('restaurant::cards.name_en')" :value="old('name_en', $c->name_en)" required maxlength="80" />
                <x-ui.select name="branch_id" :label="__('restaurant::cards.branch')" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()"
                    :selected="old('branch_id', $c->branch_id)" :placeholder="__('restaurant::cards.all_branches')" />
                <x-ui.select name="channel" :label="__('restaurant::cards.channel')" :options="collect($channels)->mapWithKeys(fn ($ch) => [$ch => __('restaurant::cards.channel_'.$ch)])->all()"
                    :selected="old('channel', $c->channel)" required />
                <x-ui.field name="sort" type="number" numeric :label="__('restaurant::cards.sort')" :value="old('sort', $c->sort)" min="0" max="9999" />
                <x-ui.field name="starts_at" type="time" :label="__('restaurant::cards.starts_at')" :value="old('starts_at', $c->starts_at ? substr((string) $c->starts_at, 0, 5) : null)"
                    :hint="__('restaurant::cards.hours_hint')" />
                <x-ui.field name="ends_at" type="time" :label="__('restaurant::cards.ends_at')" :value="old('ends_at', $c->ends_at ? substr((string) $c->ends_at, 0, 5) : null)" />
            </div>
            <fieldset class="mt-3" data-card-days>
                <legend class="text-sm font-medium">{{ __('restaurant::cards.days') }}</legend>
                <div class="mt-1 flex flex-wrap gap-3">
                    @for ($d = 1; $d <= 7; $d++)
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                            <input type="checkbox" name="days[]" value="{{ $d }}" class="size-4" @checked(in_array((string) $d, $days, true))> {{ __('restaurant::cards.day_'.$d) }}
                        </label>
                    @endfor
                </div>
                @error('days') <p class="mt-1 text-sm text-(--color-danger)" role="alert">{{ $message }}</p> @enderror
            </fieldset>
            @if ($c->exists)
                <label class="mt-3 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $c->is_active))> {{ __('restaurant::cards.active') }}
                </label>
            @endif
        </section>
        <x-ui.form-actions :cancel="$c->exists ? route('restaurant.card.show', $c->id) : route('restaurant.card.index')" :save="__('restaurant::cards.save')" />
    </form>
</x-layouts.app>
