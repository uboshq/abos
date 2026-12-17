<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\Booking;

/** ⭐ অনলাইনের অনুরোধ — দেখা `service.job.view`; নেওয়া বা না বলা `service.job.create` (জমা নেওয়ার হাত) */
class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, Booking $booking): bool
    {
        return $user->can('service.job.view');
    }

    public function handle(User $user, Booking $booking): bool
    {
        return $booking->isNew() && $user->can('service.job.create');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Booking $booking): bool
    {
        return false;
    }

    public function delete(User $user, Booking $booking): bool
    {
        return false;
    }
}
