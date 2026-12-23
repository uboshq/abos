{{-- ⭐ কাজের জায়গার ফর্ম — কোড, নাম, ধরন, ঘণ্টায় শ্রম আর মেশিনের হার (প্রোডাকশন স্যুট ধাপ ৪) --}}
<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header :title="$center->exists ? $center->code.' · '.$center->name() : __('production::action.new_work_center')"
                          :subtitle="__('production::message.wc_subtitle')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ $center->exists ? route('production.workcenter.update', $center) : route('production.workcenter.store') }}">
        @csrf
        @if ($center->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="code" :label="__('production::field.wc_code')" :value="old('code', $center->code)" maxlength="30" required />
                <x-ui.field name="name_en" :label="__('production::field.wc_name_en')" :value="old('name_en', $center->name_en)" maxlength="120" required />
                <x-ui.field name="name_bn" :label="__('production::field.wc_name_bn')" :value="old('name_bn', $center->name_bn)" maxlength="120" />
                <x-ui.select name="kind" :label="__('production::field.wc_kind')"
                             :options="collect(\App\Modules\Production\Models\WorkCenter::KINDS)->mapWithKeys(fn ($k) => [$k => __('production::field.wc_kind_'.$k)])->all()"
                             :selected="old('kind', $center->kind)" required />
                <x-ui.field name="labour_rate" type="number" numeric step="0.01" min="0" :label="__('production::field.labour_rate')"
                            :value="old('labour_rate', $center->labour_rate)" :hint="__('production::field.labour_rate_hint')" required />
                <x-ui.field name="machine_rate" type="number" numeric step="0.01" min="0" :label="__('production::field.machine_rate')"
                            :value="old('machine_rate', $center->machine_rate)" :hint="__('production::field.machine_rate_hint')" required />
                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $center->is_active ?? true))
                           class="size-4 rounded-(--radius-field) border-(--color-border)">
                    {{ __('production::field.active') }}
                </label>
                <div class="sm:col-span-2 lg:col-span-4">
                    <x-ui.field name="note" :label="__('production::field.note')" :value="old('note', $center->note)" maxlength="300" />
                </div>
            </div>
        </section>

        {{-- ⭐ ধারণক্ষমতা — দিনের মিনিট = শিফট × ঘণ্টা × মেশিন × দক্ষতা % ([[WorkCenter::minutesOn()]]); বাইরের কারিগরে লাগে না --}}
        <section data-boxed data-wc-capacity class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-sm font-semibold">{{ __('production::section.cap_capacity') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="shifts" type="number" numeric step="1" min="0" max="3" :label="__('production::field.cap_shifts')"
                            :value="old('shifts', $center->shifts ?? 1)" />
                <x-ui.field name="shift_hours" type="number" numeric step="0.25" min="0" max="24" :label="__('production::field.cap_shift_hours')"
                            :value="old('shift_hours', $center->shift_hours ?? '8')" required />
                <x-ui.field name="units" type="number" numeric step="1" min="0" :label="__('production::field.cap_units')"
                            :value="old('units', $center->units ?? 1)" required />
                <x-ui.field name="efficiency" type="number" numeric step="0.5" min="1" max="200" :label="__('production::field.cap_efficiency')"
                            :value="old('efficiency', $center->efficiency ?? '100')" :hint="__('production::field.cap_efficiency_hint')" required />
            </div>
            <fieldset class="mt-3">
                <input type="hidden" name="off_days_sent" value="1">
                <legend class="mb-1 text-sm">{{ __('production::field.cap_off_days') }}</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (\App\Modules\Production\Models\WorkCenter::WEEKDAYS as $wd)
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                            <input type="checkbox" name="off_days[]" value="{{ $wd }}" @checked(in_array($wd, array_map('intval', (array) old('off_days', $center->offDays())), true))
                                   class="size-4 rounded-(--radius-field) border-(--color-border)">
                            {{ __('production::field.weekday_'.$wd) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </section>

        <x-ui.form-actions :cancel="route('production.workcenter.index')" />
    </form>
</x-layouts.app>
