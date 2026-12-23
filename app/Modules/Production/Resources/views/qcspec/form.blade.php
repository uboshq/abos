{{--
    ⭐ মাপকাঠির ছকের ফর্ম — কোড, নাম, পণ্য, আর মাপের সারি ([[QcSpecController]])।
    ⓘ সারি সংখ্যার (একক, নিচের/উপরের সীমা — একটা খালি = সেদিকে খোলা) বা হ্যাঁ/না; খালি নামের সারি বাদ। Alpine ছাড়া, ঘর আগে থেকে বসানো।
--}}
@php
    $old = old('lines');
    $lines = is_array($old) ? array_values($old) : $spec->lines->map(fn ($l) => [
        'name' => (string) $l->name, 'kind' => (string) $l->kind, 'unit' => (string) $l->unit,
        'min_value' => $l->min_value === null ? '' : rtrim(rtrim((string) $l->min_value, '0'), '.'),
        'max_value' => $l->max_value === null ? '' : rtrim(rtrim((string) $l->max_value, '0'), '.'),
    ])->values()->all();
    $productOptions = $products->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->name()])->all();
    $kindOptions = collect(\App\Modules\Production\Models\QcSpecLine::KINDS)->mapWithKeys(fn ($k) => [$k => __('production::field.qc_kind_'.$k)])->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header :title="$spec->exists ? $spec->code.' · '.$spec->name : __('production::action.new_qc_spec')"
                          :subtitle="__('production::message.qc_spec_subtitle')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ $spec->exists ? route('production.qcspec.update', $spec) : route('production.qcspec.store') }}" data-qc-spec-form>
        @csrf
        @if ($spec->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="code" :label="__('production::field.qc_code')" :value="old('code', $spec->code)" maxlength="30" required />
                <x-ui.field name="name" :label="__('production::field.qc_name')" :value="old('name', $spec->name)" maxlength="120" required />
                <x-ui.select name="product_id" :label="__('production::field.product')" placeholder="—" :options="$productOptions"
                             :selected="old('product_id', $spec->product_id)" required />
                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $spec->is_active ?? true))
                           class="size-4 rounded-(--radius-field) border-(--color-border)">
                    {{ __('production::field.active') }}
                </label>
                <div class="sm:col-span-2 lg:col-span-4">
                    <x-ui.field name="note" :label="__('production::field.note')" :value="old('note', $spec->note)" maxlength="300" />
                </div>
            </div>
        </section>

        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.qc_lines') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('production::message.qc_lines_note') }}</p>
            <div class="space-y-2">
                @for ($i = 0; $i < $rows; $i++)
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5" data-qc-line="{{ $i }}">
                        <x-ui.field :name="'lines['.$i.'][name]'" :id="'ql-'.$i.'-name'" :label="__('production::field.qc_line_name')" :value="$lines[$i]['name'] ?? ''" maxlength="80" />
                        <x-ui.select :name="'lines['.$i.'][kind]'" :id="'ql-'.$i.'-kind'" :label="__('production::field.qc_kind')" :options="$kindOptions"
                                     :selected="$lines[$i]['kind'] ?? 'number'" />
                        <x-ui.field :name="'lines['.$i.'][unit]'" :id="'ql-'.$i.'-unit'" :label="__('production::field.qc_unit')" :value="$lines[$i]['unit'] ?? ''" maxlength="20" />
                        <x-ui.field :name="'lines['.$i.'][min_value]'" :id="'ql-'.$i.'-min'" type="number" numeric step="0.0001" :label="__('production::field.qc_min')" :value="$lines[$i]['min_value'] ?? ''" />
                        <x-ui.field :name="'lines['.$i.'][max_value]'" :id="'ql-'.$i.'-max'" type="number" numeric step="0.0001" :label="__('production::field.qc_max')" :value="$lines[$i]['max_value'] ?? ''" />
                    </div>
                @endfor
            </div>
        </section>

        <x-ui.form-actions :cancel="route('production.qcspec.index')" />
    </form>
</x-layouts.app>
