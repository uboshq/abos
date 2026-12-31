<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ConnectionCheck;
use App\Modules\Commerce\Support\ShipmentStatus;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D7 (29 Dec 2026) — নিজের রাইডার "কুরিয়ার" হিসেবে: পার্সেল, ধাপ আর COD-এর রসিদ কুরিয়ারের একই ইঞ্জিনে ([[Shipments]])।
 *
 * ⓘ বাইরের সার্ভার নেই — ধাপ রাইডারের যাত্রা থেকে ([[RiderRun]]); যাত্রা বদলায় কেবল [[QuickCommerce::step()]]।
 * ⛔ অর্ডারের পাতা থেকে সরাসরি "own" বুক হয় না — কেবল তোলার সারি থেকে রাইডার বেছে ([[QuickCommerce::dispatch()]])।
 */
final class OwnRiders implements Courier
{
    private static bool $dispatching = false;

    /**
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function dispatching(Closure $fn): mixed
    {
        self::$dispatching = true;

        try {
            return $fn();
        } finally {
            self::$dispatching = false;
        }
    }

    public function book(CourierAccount $account, array $parcel, ?DeliveryZone $zone): Booked
    {
        if (! self::$dispatching) {
            throw ValidationException::withMessages(['courier' => __('commerce::quick.refuse.use_queue')]);
        }

        return new Booked('OWN-'.Str::upper(Str::random(10)), null, null, ['invoice' => $parcel['invoice']]);
    }

    public function track(CourierAccount $account, Shipment $shipment): Tracked
    {
        $run = RiderRun::query()->where('shipment_id', $shipment->id)->latest('id')->first();

        $status = match ($run?->status) {
            RiderRun::OUT => ShipmentStatus::IN_TRANSIT,
            RiderRun::DELIVERED => ShipmentStatus::DELIVERED,
            RiderRun::FAILED => ShipmentStatus::RETURNED,
            RiderRun::ASSIGNED => ShipmentStatus::BOOKED,
            default => null,
        };

        return new Tracked($status, $run?->note, null, ['run' => $run?->id, 'status' => $run?->status]);
    }

    public function check(CourierAccount $account): ConnectionCheck
    {
        return ConnectionCheck::works();
    }

    public function has(CourierAccount $account, string $invoice): ?bool
    {
        return false;
    }

    /** ⓘ রাইডারের যাত্রা বাতিল তাঁর নিজের পর্দায় ([[QuickCommerce::step()]]) */
    public function cancel(CourierAccount $account, Shipment $shipment): bool
    {
        return false;
    }

    public function places(CourierAccount $account, string $level, ?int $parent): array
    {
        return [];
    }

    public function hookConsignment(CourierAccount $account, array $input, array $headers): ?string
    {
        return null;
    }
}
