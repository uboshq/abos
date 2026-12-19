{{-- ⓘ যে শাখায় চলবে — কোনোটা না বাছলে সব শাখায় (`branches` = null) --}}
@php($chosen = array_map('intval', (array) old('branches', $selected ?? [])))
<fieldset class="mt-3" data-plan-branches>
    <legend class="text-sm font-medium">{{ __('beauty::plan.field.branches') }}</legend>
    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::plan.field.branches_hint') }}</p>
    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        @foreach ($branches as $id => $name)
            <label class="flex min-h-(--spacing-touch) items-center gap-2">
                <input type="checkbox" name="branches[]" value="{{ $id }}" class="size-4" @checked(in_array((int) $id, $chosen, true))>
                {{ $name }}
            </label>
        @endforeach
    </div>
    @error('branches') <p class="mt-1 text-sm text-(--color-danger)" role="alert">{{ $message }}</p> @enderror
</fieldset>
