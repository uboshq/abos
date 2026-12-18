@props(['entity'])

{{--
    ⭐ CRM ষষ্ঠ তালিকা ৪৯ — তালিকার ছাঁকনি, কোম্পানির নিজস্ব ঘর ধরে ([[CustomFieldService::filter()]])।
    ⓘ নাম cf[key] — তালিকার GET ফর্মের ভিতরে; কোনো ঘর না থাকলে কিছুই আঁকা হয় না।
--}}
@php
    $fields = app(\App\Core\Services\CustomFieldService::class)->fieldsFor($entity);
    $given = (array) request()->query('cf', []);
@endphp

@if ($fields->isNotEmpty())
    <div data-custom-field-filters class="flex flex-wrap items-end gap-3 border-b border-(--color-border) px-3 py-2">
        @foreach ($fields as $field)
            @php
                $name = 'cf['.$field->key.']';
                $current = is_string($given[$field->key] ?? null) ? $given[$field->key] : null;
            @endphp
            @if ($field->type === 'select')
                <x-ui.select :name="$name" :label="$field->label()"
                             :options="collect($field->optionList())->mapWithKeys(fn ($o) => [$o => $o])"
                             :selected="$current" placeholder="-" />
            @elseif ($field->type === 'boolean')
                <x-ui.select :name="$name" :label="$field->label()"
                             :options="['1' => __('core.yes'), '0' => __('core.no')]" :selected="$current" placeholder="-" />
            @else
                <x-ui.field :name="$name" :label="$field->label()"
                            :type="match ($field->type) { 'number' => 'number', 'date' => 'date', default => 'text' }" :value="$current" />
            @endif
        @endforeach
        <x-ui.button type="submit" tone="secondary">{{ __('core.custom_field.filter') }}</x-ui.button>
    </div>
@endif
