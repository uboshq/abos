{{-- ⭐ ফাঁক ৬৩ — মাঠের ভিজিটের ক্যালেন্ডার ([[FieldVisitController::board()]]): টেকনিশিয়ান ধরে সারি, দিনে ঘণ্টা, সপ্তাহে দিন --}}
@php
    $step = $week ? 7 : 1;
    $go = fn (int $days) => route('service.field.board', ['date' => $day->copy()->addDays($days)->toDateString(), 'view' => $week ? 'week' : 'day']);
    $head = fn ($slot) => $week ? \Illuminate\Support\Carbon::parse($slot)->translatedFormat('D d/m') : sprintf('%02d:00', $slot);
    $leaveOn = fn ($t, $slot) => $t->off_until !== null
        && ($week ? \Illuminate\Support\Carbon::parse($slot)->lte($t->off_until) : $day->lte($t->off_until));
    // ⭐ ফাঁক ৩৪৯ — ঘরের দিনটা: কোম্পানির ছুটির দিন? টেকনিশিয়ানের সাপ্তাহিক ছুটি?
    $dateOf = fn ($slot) => $week ? \Illuminate\Support\Carbon::parse($slot) : $day;
    $holidayOn = fn ($slot) => in_array($dateOf($slot)->toDateString(), $holidays ?? [], true);
    $dayOffOn = fn ($t, $slot) => ! $t->worksOn($dateOf($slot));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.field_board') }}</x-slot:title>
    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="date" type="date" :label="__('service::field.visit_at')" :value="$day->toDateString()" /></div>
        <div class="w-36"><x-ui.select name="view" :label="__('service::field.board_view')" :value="$week ? 'week' : 'day'"
            :options="['day' => __('service::field.board_day'), 'week' => __('service::field.board_week')]" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <a class="text-sm font-medium text-(--color-link) hover:underline" href="{{ $go(-$step) }}">← {{ __('service::field.board_before') }}</a>
        <a class="text-sm font-medium text-(--color-link) hover:underline" href="{{ $go($step) }}">{{ __('service::field.board_after') }} →</a>
    </form>
    <p class="mb-2 text-sm text-(--color-ink-muted)">
        {{ $week ? $from->format('d/m/Y').' – '.$to->format('d/m/Y') : $day->format('d/m/Y') }} · {{ __('service::field.board_count', ['count' => $count]) }}
    </p>
    <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        @if ($technicians->isEmpty())
            <x-ui.empty-state :message="__('service::field.board_no_technicians')" />
        @else
            <table class="ui-grid is-dense">
                <thead>
                    <tr>
                        <th class="w-40">{{ __('service::field.technician') }}</th>
                        @foreach ($slots as $slot)
                            <th class="min-w-28" @if ($holidayOn($slot)) data-board-holiday @endif>{{ $head($slot) }}@if ($holidayOn($slot)) <span class="block text-xs text-(--color-danger)">{{ __('service::field.avail_state.holiday') }}</span>@endif</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($technicians as $t)
                        <tr>
                            <th class="text-left font-medium">
                                {{ $t->name() }}
                                @if (! empty($routes[$t->id]))
                                    <a href="{{ $routes[$t->id] }}" target="_blank" rel="noopener noreferrer" class="block text-xs text-(--color-link) hover:underline" data-day-route>{{ __('service::field.day_route') }}</a>
                                @endif
                                @if ($t->off_until !== null && $t->off_until->gte($from))
                                    <span class="block text-xs text-(--color-danger)">{{ __('service::field.off_until') }} {{ $t->off_until->format('d/m') }}</span>
                                @endif
                            </th>
                            @foreach ($slots as $slot)
                                <td class="align-top">
                                    @if ($leaveOn($t, $slot))
                                        <span class="text-xs text-(--color-ink-muted)">{{ __('service::field.board_leave') }}</span>
                                    @elseif ($dayOffOn($t, $slot))
                                        <span class="text-xs text-(--color-ink-muted)" data-board-day-off>{{ __('service::field.avail_state.day_off') }}</span>
                                    @endif
                                    @foreach ($cells[$t->id][$slot] ?? [] as $v)
                                        <a class="block text-xs text-(--color-link) hover:underline" data-visit="{{ $v->id }}"
                                           href="{{ route('service.field.show', ['visit' => $v->id]) }}">
                                            {{ $v->scheduled_at->format('H:i') }} · {{ $v->job?->document_no }} · {{ __('service::field.field_state_is.'.$v->state) }}
                                        </a>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layouts.app>
