{{-- Beauty plan rows 17/73 - one reply's row menu on the desk list ([[RepliesController]]): mark it dealt with, open the booking's day, open the guest --}}
@php
    use App\Modules\Beauty\Models\InboundReply;

    $booking = $r->appointment_id ? $bookings->get($r->appointment_id) : null;
    $guest = $r->customer_id ? $customers->get($r->customer_id) : null;
    $user = auth()->user();
    $open = $r->outcome === InboundReply::FOR_DESK && $r->seen_at === null;

    $items = [
        $open && $user?->can('beauty.appointment.update')
            ? ['label' => __('beauty::booking.two_way.seen'), 'url' => route('beauty.replies.seen', $r->id), 'method' => 'post', 'icon' => 'check', 'tone' => 'success']
            : ['label' => __('beauty::booking.two_way.seen'), 'icon' => 'check', 'off' => $open ? __('beauty::booking.two_way.off_not_allowed') : __('beauty::booking.two_way.off_nothing')],
        $booking !== null
            ? ['label' => __('beauty::booking.two_way.open_day'), 'icon' => 'calendar', 'url' => route('beauty.calendar', ['date' => \Carbon\CarbonImmutable::parse((string) $booking->getRawOriginal('starts_at'), 'UTC')->setTimezone(config('app.timezone'))->toDateString()])]
            : ['label' => __('beauty::booking.two_way.open_day'), 'icon' => 'calendar', 'off' => __('beauty::booking.two_way.off_several')],
        $guest !== null && $user?->can('beauty.view')
            ? ['label' => __('beauty::booking.two_way.open_guest'), 'icon' => 'person', 'url' => route('beauty.customer.show', $guest)]
            : ['label' => __('beauty::booking.two_way.open_guest'), 'icon' => 'person', 'off' => __('beauty::booking.two_way.off_no_guest')],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
