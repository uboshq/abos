{{--
    নিজের ধরনের রেকর্ডের ঘর — লেখার ঘর ([[CustomObjectController]])। যাচাই আর লেখা নিজস্ব ঘরের ইঞ্জিনে ([[CustomFieldService]])।
    ⓘ x-ui.custom-fields স্থির drillSourceType() ডাকে; এখানে প্রতিটা ধরনের ঘর আলাদা, তাই নিজে আঁকা — নামগুলো একই (custom[key])।
--}}
@foreach ($fields as $field)
    @if ($field->type === 'boolean')
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="custom[{{ $field->key }}]" value="0">
            <input type="checkbox" name="custom[{{ $field->key }}]" value="1" @checked(old('custom.' . $field->key, $current[$field->key] ?? null) === '1' || old('custom.' . $field->key, $current[$field->key] ?? null) === 1)>
            {{ $field->label() }}
        </label>
    @elseif ($field->type === 'select')
        <x-ui.select name="custom[{{ $field->key }}]" id="custom-{{ $field->key }}" :label="$field->label()"
                     :options="collect($field->optionList())->mapWithKeys(fn ($o) => [$o => $o])->all()"
                     :placeholder="__('crm::object.none_picked')" :selected="old('custom.' . $field->key, $current[$field->key] ?? null)" :required="(bool) $field->is_required" />
    @else
        <x-ui.field name="custom[{{ $field->key }}]" id="custom-{{ $field->key }}" :label="$field->label()"
                    :type="$field->type === 'number' ? 'number' : ($field->type === 'date' ? 'date' : 'text')" step="any"
                    :value="old('custom.' . $field->key, $current[$field->key] ?? '')" :required="(bool) $field->is_required" />
    @endif
@endforeach
