{{-- Beauty plan row 18 - the professional's own calendar link ([[StaffCalendarController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::booking.staff_calendar.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::booking.staff_calendar.title')" :subtitle="__('beauty::booking.staff_calendar.hint')" />

    @if ($me === null)
        <p data-not-a-professional class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">{{ __('beauty::foh.my_day.not_linked') }}</p>
    @else
        @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
        <section data-boxed data-my-calendar class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            @if ($url)
                <label for="calendar-url" class="block font-semibold">{{ __('beauty::booking.staff_calendar.your_link') }}</label>
                <input id="calendar-url" type="text" readonly value="{{ $url }}" data-calendar-url class="w-full rounded-(--radius-field) border border-(--color-border) px-2 py-2 font-mono text-xs">
                <p class="text-(--color-ink-muted)">{{ __('beauty::booking.staff_calendar.once') }}</p>
            @elseif ($me->calendar_token_hash !== null)
                <p data-calendar-on>{{ __('beauty::booking.staff_calendar.on') }}</p>
            @else
                <p data-calendar-off class="text-(--color-ink-muted)">{{ __('beauty::booking.staff_calendar.off') }}</p>
            @endif
            <ul class="list-disc space-y-1 ps-5 text-(--color-ink-muted)">
                <li>{{ __('beauty::booking.staff_calendar.how_google') }}</li>
                <li>{{ __('beauty::booking.staff_calendar.how_phone') }}</li>
                <li>{{ __('beauty::booking.staff_calendar.private') }}</li>
            </ul>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('beauty.my_calendar.issue') }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary">{{ $me->calendar_token_hash !== null ? __('beauty::booking.staff_calendar.new') : __('beauty::booking.staff_calendar.make') }}</x-ui.button>
                </form>
                @if ($me->calendar_token_hash !== null)
                    <form method="POST" action="{{ route('beauty.my_calendar.revoke') }}">
                        @csrf
                        <x-ui.button type="submit">{{ __('beauty::booking.staff_calendar.remove') }}</x-ui.button>
                    </form>
                @endif
            </div>
        </section>
    @endif
</x-layouts.app>
