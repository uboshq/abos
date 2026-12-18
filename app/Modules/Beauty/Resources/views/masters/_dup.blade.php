{{-- ⭐ বিউটি মাস্টার — নামে মিল পেলে "এটা আলাদা" টিকের ঘর; $field = যে নামের ঘরে নকলের ভুল আসে ([[DuplicationEngine]]) --}}
@php
    $dupError = $errors->first($field);
    $dupShow = old('allow_duplicate') || ($dupError !== '' && str_starts_with($dupError, __('core.duplicate.name_matches')));
@endphp
@if ($dupShow)
    <label class="mt-2 flex items-center gap-2 text-sm" data-allow-duplicate>
        <input type="checkbox" name="allow_duplicate" value="1" class="size-4" @checked(old('allow_duplicate'))>
        {{ __('core.duplicate.allow') }}
    </label>
@endif
