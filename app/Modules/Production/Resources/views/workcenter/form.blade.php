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

        <x-ui.form-actions :cancel="route('production.workcenter.index')" />
    </form>
</x-layouts.app>
