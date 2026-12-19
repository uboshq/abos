{{-- ⭐ ক্যালেন্ডারের সপ্তাহ আর মাস (পরিকল্পনা §13 সারি ১) — দিনে চাপলে সেই দিনের ক্যালেন্ডার --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.calendar') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::menu.calendar')"
        :subtitle="$span === 'week' ? __('beauty::calendar.week_title', ['from' => $first->translatedFormat('j M'), 'to' => $last->translatedFormat('j M Y')]) : $first->translatedFormat('F Y')" />

    <div class="mb-3 flex flex-wrap items-center gap-2" data-calendar-bar>
        <a href="{{ route('beauty.calendar.range', ['span' => $span, 'date' => $prev]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm" rel="prev">‹ {{ __($span === 'week' ? 'beauty::calendar.prev_week' : 'beauty::calendar.prev_month') }}</a>
        <a href="{{ route('beauty.calendar.range', ['span' => $span]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm">{{ __('beauty::calendar.today') }}</a>
        <a href="{{ route('beauty.calendar.range', ['span' => $span, 'date' => $next]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm" rel="next">{{ __($span === 'week' ? 'beauty::calendar.next_week' : 'beauty::calendar.next_month') }} ›</a>
        <nav class="flex flex-wrap gap-1 text-sm" aria-label="{{ __('beauty::calendar.views') }}" data-calendar-views>
            <a href="{{ route('beauty.calendar', ['date' => $first->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('beauty::calendar.by_pro') }}</a>
            <a href="{{ route('beauty.calendar', ['date' => $first->toDateString(), 'by' => 'room']) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('beauty::calendar.by_room') }}</a>
            <a href="{{ route('beauty.calendar.range', ['span' => 'week', 'date' => $first->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" @if ($span === 'week') aria-current="page" @endif>{{ __('beauty::calendar.week') }}</a>
            <a href="{{ route('beauty.calendar.range', ['span' => 'month', 'date' => $first->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" @if ($span === 'month') aria-current="page" @endif>{{ __('beauty::calendar.month') }}</a>
        </nav>
    </div>

    @if ($span === 'week')
        <div class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" data-boxed data-calendar-week>
            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-start">{{ __('beauty::calendar.professional') }}</th>
                        @foreach ($days as $d)
                            <th scope="col" class="text-center">
                                <a href="{{ route('beauty.calendar', ['date' => $d->toDateString()]) }}" class="underline">{{ $d->translatedFormat('D j') }}</a>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row" class="text-start font-medium">{{ $row['name'] }}</th>
                            @foreach ($row['cells'] as $cell)
                                <td class="text-center tabular-nums" data-calendar-cell="{{ $cell['date'] }}">
                                    @if ($cell['busy'] === null)
                                        <span class="text-(--color-ink-muted)">{{ __('beauty::calendar.off') }}</span>
                                    @else
                                        <span class="block">{{ __('beauty::calendar.n_bookings', ['n' => $cell['count']]) }}</span>
                                        <span class="block text-xs {{ $cell['busy'] >= 85 ? 'text-(--color-danger)' : 'text-(--color-ink-muted)' }}">{{ __('beauty::calendar.busy', ['p' => $cell['busy']]) }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" class="text-start">{{ __('beauty::calendar.day_total') }}</th>
                        @foreach ($days as $d)
                            <td class="text-center font-semibold tabular-nums">{{ $totals[$d->toDateString()] }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    @else
        <div class="grid grid-cols-7 gap-1 text-sm" data-calendar-month>
            @foreach (array_slice($days, 0, 7) as $d)
                <div class="px-1 text-center text-xs font-semibold text-(--color-ink-muted)" aria-hidden="true">{{ $d->startOfWeek(\Carbon\CarbonImmutable::SATURDAY)->addDays($loop->index)->translatedFormat('D') }}</div>
            @endforeach
            @for ($pad = 0; $pad < $first->diffInDays($first->startOfWeek(\Carbon\CarbonImmutable::SATURDAY), true); $pad++)
                <div aria-hidden="true"></div>
            @endfor
            @foreach ($days as $d)
                <a href="{{ route('beauty.calendar', ['date' => $d->toDateString()]) }}" data-calendar-day="{{ $d->toDateString() }}"
                   class="flex min-h-16 flex-col rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-1.5 {{ $d->isToday() ? 'ring-2 ring-(--color-accent)' : '' }}">
                    <span class="font-semibold">{{ $d->format('j') }}</span>
                    @if ($totals[$d->toDateString()] > 0)
                        <span class="mt-auto text-xs">{{ __('beauty::calendar.n_bookings', ['n' => $totals[$d->toDateString()]]) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</x-layouts.app>
