{{-- ⓘ বদল আর মোছা — কেবল লেখার চাবিতে; নাগালের বাইরের সারিতে নিয়ামক ৪০৩ দেয় ([[HolidayController::writable()]]) --}}
@can('hr.attendance.manage')
    <div class="flex justify-end gap-1">
        <a href="{{ route('hr.holiday.edit', $holiday->id) }}"
           class="rounded-(--radius-field) px-2 py-1 text-2xs text-(--color-ink-muted)
                  transition-colors hover:bg-(--color-surface-hover)">{{ __('hr::action.edit') }}</a>
        <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('hr.holiday.destroy', $holiday->id) }}">
            @csrf
            @method('DELETE')
            <x-ui.button size="sm" tone="ghost" type="submit" class="text-2xs transition-colors">
                {{ __('hr::action.delete') }}
            </x-ui.button>
        </form>
    </div>
@endcan
