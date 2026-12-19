{{-- ⓘ হ্যাঁ/না ঘরগুলো — $flags = [নাম => লেবেল], $record থেকে আগের মান --}}
<div class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm">
    @foreach ($flags as $flag => $label)
        <label class="flex min-h-(--spacing-touch) items-center gap-2">
            <input type="hidden" name="{{ $flag }}" value="0">
            <input type="checkbox" name="{{ $flag }}" value="1" class="size-4" @checked(old($flag, $record->{$flag}))>
            {{ $label }}
        </label>
    @endforeach
</div>
