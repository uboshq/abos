<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Http\Controllers\GroupBookingController;

/** ⭐ দলের বুকিংয়ের তালিকার ছাঁকনি আর সাজানো ([[GroupBookingController::index()]]) — তারিখ (শাখার দিন), অবস্থা, ধরন */
final class GroupListFilters
{
    public const SORTS = ['oldest' => ['starts_at', 'asc'], 'newest' => ['starts_at', 'desc']];

    public const STATES = [BookingFlow::REQUESTED, BookingFlow::CONFIRMED, BookingFlow::ARRIVED, BookingFlow::IN_SERVICE,
        BookingFlow::COMPLETED, BookingFlow::PARTLY_DONE, BookingFlow::CANCELLED, BookingFlow::NO_SHOW];

    public static function set(string $tz): FilterSet
    {
        return Columns::set([
            BeautyFacets::localDates('starts_at', __('beauty::list.filter.day'), $tz),
            BeautyFacets::choice('booking_state', 'state', self::STATES, 'beauty::foh.today.state_is.'),
            BeautyFacets::choice('mode', 'group_mode', GroupBookingController::MODES, 'beauty::foh.group.mode_is.', '◈'),
        ]);
    }
}
