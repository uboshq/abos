<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Core\Events\CourierSpoke;
use App\Modules\Sales\Services\ChallanParcels;
use Throwable;

/** কুরিয়ার চালানের পার্সেলের খবর দিলে তার সার্ভারে জিজ্ঞেস ([[ChallanParcels::heard()]]); অচেনা নম্বর নীরবে বাদ */
final class AskWhereTheParcelIs
{
    public function __construct(private readonly ChallanParcels $parcels) {}

    public function handle(CourierSpoke $event): void
    {
        try {
            $this->parcels->heard((int) $event->payload['courier_id'], (string) $event->payload['consignment']);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
