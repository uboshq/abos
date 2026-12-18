{{--
    ⭐ টেবিল বুকিং — দিন ধরে তালিকা, নতুন বুকিং, টেবিল দেওয়া, বসানো, না-আসা, বাতিল (মালিক, ১৭ ডিসেম্বর ২০২৬; [[ReservationController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($tone = ['booked' => 'info', 'seated' => 'success', 'no_show' => 'danger', 'cancelled' => 'draft'])
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.reservation') }}</x-slot:title>

    <div class="space-y-4" data-rest-bookings>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.reservation') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::bookings.lead') }}</p>
            </div>
            <form method="GET" class="flex items-end gap-2">
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.day') }}
                    <input type="date" name="date" value="{{ $day->toDateString() }}" class="{{ $field }}">
                </label>
                <x-ui.button type="submit">{{ __('restaurant::bookings.show') }}</x-ui.button>
            </form>
        </div>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.reservation.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-booking-new>
                @csrf
                <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::bookings.new') }}</h2>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.guest_name') }}
                    <input name="guest_name" value="{{ old('guest_name') }}" required maxlength="80" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.guest_phone') }}
                    <input name="guest_phone" value="{{ old('guest_phone') }}" required maxlength="30" inputmode="tel" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.party_size') }}
                    <input name="party_size" type="number" min="1" max="200" value="{{ old('party_size', 2) }}" required class="{{ $field }} text-right">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.table') }}
                    <select name="table_id" class="{{ $field }}">
                        <option value="">{{ __('restaurant::bookings.later') }}</option>
                        @foreach ($tables as $t)
                            <option value="{{ $t->id }}" @selected((int) old('table_id') === $t->id)>{{ $t->label() }} ({{ $t->seats }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.date') }}
                    <input name="date" type="date" value="{{ old('date', $day->toDateString()) }}" required class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.time') }}
                    <input name="time" type="time" value="{{ old('time', '19:30') }}" required class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.minutes') }}
                    <input name="minutes" type="number" min="15" max="600" step="15" value="{{ old('minutes', 90) }}" class="{{ $field }} text-right">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::bookings.note') }}
                    <input name="note" value="{{ old('note') }}" maxlength="300" class="{{ $field }}">
                </label>
                <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('restaurant::bookings.book_btn') }}</x-ui.button></div>
            </form>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-booking-list>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::bookings.when') }}</th>
                            <th>{{ __('restaurant::bookings.guest_name') }}</th>
                            <th class="text-right">{{ __('restaurant::bookings.party_size') }}</th>
                            <th>{{ __('restaurant::bookings.table') }}</th>
                            <th>{{ __('restaurant::bookings.status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bookings as $b)
                            <tr data-booking-row="{{ $b->id }}" data-status="{{ $b->status }}">
                                <td class="tabular-nums">{{ $b->starts_at->format('H:i') }}–{{ $b->endsAt()->format('H:i') }}</td>
                                <td>{{ $b->guest_name }}<br><span class="text-xs">{{ $b->guest_phone }}{{ $b->note ? ' · '.$b->note : '' }}</span></td>
                                <td class="text-right tabular-nums">{{ $b->party_size }}</td>
                                <td>
                                    @if ($b->status === 'booked' && $canManage)
                                        <form method="POST" action="{{ route('restaurant.reservation.assign', $b->id) }}" class="flex items-end gap-2">
                                            @csrf
                                            <select name="table_id" class="{{ $field }}" aria-label="{{ __('restaurant::bookings.table') }}">
                                                @foreach ($tables as $t)
                                                    <option value="{{ $t->id }}" @selected($b->table_id === $t->id)>{{ $t->label() }} ({{ $t->seats }})</option>
                                                @endforeach
                                            </select>
                                            <x-ui.button type="submit">{{ __('restaurant::bookings.give_table') }}</x-ui.button>
                                        </form>
                                    @else
                                        {{ $b->table?->label() ?? '—' }}
                                    @endif
                                </td>
                                <td><x-ui.badge :tone="$tone[$b->status] ?? 'draft'">{{ __('restaurant::bookings.status_'.$b->status) }}</x-ui.badge>
                                    @if ($b->order)<br><a class="text-xs underline" href="{{ route('restaurant.order.show', $b->order->id) }}">{{ $b->order->order_no }}</a>@endif</td>
                                <td class="whitespace-nowrap">
                                    @if ($b->status === 'booked')
                                        @if ($canSeat && $b->table_id)
                                            <form method="POST" action="{{ route('restaurant.reservation.seat', $b->id) }}" class="inline">
                                                @csrf
                                                <x-ui.button type="submit" tone="success">{{ __('restaurant::bookings.seat') }}</x-ui.button>
                                            </form>
                                        @endif
                                        @if ($canManage)
                                            <form method="POST" action="{{ route('restaurant.reservation.close', $b->id) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="status" value="no_show">
                                                <x-ui.button type="submit">{{ __('restaurant::bookings.no_show_btn') }}</x-ui.button>
                                            </form>
                                            <form method="POST" action="{{ route('restaurant.reservation.close', $b->id) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="status" value="cancelled">
                                                <x-ui.button type="submit" tone="danger">{{ __('restaurant::bookings.cancel_btn') }}</x-ui.button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::bookings.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
