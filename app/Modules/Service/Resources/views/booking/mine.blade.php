{{-- ⭐ ফাঁক ৩৯ — গ্রাহকের নিজের অনুরোধ: দিন বদল বা বাতিল, লগইন ছাড়া ([[BookingController::mine()]]) --}}
@php
    use App\Modules\Service\Models\Booking;
@endphp
<x-auth.plain :title="__('service::field.book_mine_title')" :lead="($company?->name() ?? '').' · '.$booking->name">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
        <dt class="text-(--color-ink-muted)">{{ __('service::field.booking_state') }}</dt><dd>{{ __('service::field.booking_state_is.'.$booking->state) }}</dd>
        <dt class="text-(--color-ink-muted)">{{ __('service::field.problem') }}</dt><dd>{{ $booking->problem }}</dd>
        <dt class="text-(--color-ink-muted)">{{ __('service::field.preferred_on') }}</dt>
        <dd>{{ $booking->preferred_on?->format('d/m/Y') ?? '—' }}@if ($booking->preferred_slot) · {{ __('service::field.slot_is.'.$booking->preferred_slot) }}@endif</dd>
    </dl>
    @if ($booking->isNew())
        <form method="POST" action="{{ route('service.book.change', ['company' => $code, 'token' => $booking->manage_token]) }}" class="mt-4 grid gap-3">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <x-ui.field name="preferred_on" type="date" :label="__('service::field.preferred_on')" :value="$booking->preferred_on?->toDateString()" required />
                <x-ui.select name="preferred_slot" :label="__('service::field.preferred_slot')" :selected="$booking->preferred_slot" required
                    :options="collect(Booking::SLOTS)->mapWithKeys(fn ($s) => [$s => __('service::field.slot_is.'.$s)])->all()" />
            </div>
            <x-ui.button type="submit" tone="primary">{{ __('service::field.book_change') }}</x-ui.button>
        </form>
        <form method="POST" action="{{ route('service.book.cancel', ['company' => $code, 'token' => $booking->manage_token]) }}" class="mt-3">
            @csrf
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.book_cancel') }}</x-ui.button>
        </form>
    @else
        <p class="mt-4 text-sm text-(--color-ink-muted)">{{ __('service::field.book_mine_closed') }}</p>
    @endif
</x-auth.plain>
