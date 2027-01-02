<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\ParcelCouriers;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Couriers\BookingUnsure;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Sales\Services\CardClearing;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কমার্সের কুরিয়ার-ইঞ্জিন অন্য মডিউলকে ধার ([[ParcelCouriers]]; ২ জানুয়ারি ২০২৭) — [[CommerceGatewaysForOthers]]-এর একই ধাঁচ।
 *
 * ⛔ চাবি commerce_couriers-এ (encrypted), এই ক্লাসের বাইরে যায় না। চালক একটা ফেলে-দেওয়া Shipment পড়ে, সেটা কখনো save হয় না।
 * ⓘ নিজের রাইডার নয় — তার ধাপ আসে দোকানের অর্ডারের যাত্রা থেকে।
 */
final class CommerceCouriersForOthers implements ParcelCouriers
{
    public function __construct(
        private readonly Shipments $shipments,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function choices(): array
    {
        if (! $this->commerceIsOn()) {
            return [];
        }

        return CourierAccount::query()->where('is_active', true)->whereIn('courier', CourierAccount::OUTSIDE)->orderBy('id')->get()
            ->map(fn (CourierAccount $c) => [
                'id' => (int) $c->id,
                'courier' => $c->courier,
                'name' => __('commerce::shipment.courier.'.$c->courier).($c->sandbox ? ' · '.__('commerce::payment.sandbox') : ''),
                'cancels' => $c->courier !== 'steadfast',
            ])->values()->all();
    }

    public function zones(): array
    {
        return DeliveryZone::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public function zoneFor(?string $area): ?int
    {
        $zone = DeliveryZone::forArea($area);

        return $zone === null ? null : (int) $zone->id;
    }

    public function shipsOrderItself(int $salesOrderId): bool
    {
        return OnlineOrder::query()->where('sales_order_id', $salesOrderId)->exists();
    }

    public function book(int $courierId, array $parcel, ?int $zoneId): array
    {
        $account = $this->account($courierId, activeOnly: true);
        $zone = $zoneId === null ? null : DeliveryZone::query()->find($zoneId);

        try {
            $booked = $this->shipments->driver($account->courier)->book($account, $parcel, $zone);
        } catch (BookingUnsure) {
            return ['unsure' => true, 'consignment' => null, 'tracking' => null, 'fee' => null];
        }

        return ['unsure' => false, 'consignment' => $booked->consignmentId, 'tracking' => $booked->trackingCode, 'fee' => $booked->fee];
    }

    public function has(int $courierId, string $invoice): ?bool
    {
        $account = $this->account($courierId);

        return $this->shipments->driver($account->courier)->has($account, $invoice);
    }

    public function track(int $courierId, string $consignment, ?string $tracking): array
    {
        $account = $this->account($courierId);
        $tracked = $this->shipments->driver($account->courier)->track($account, $this->parcel($account, $consignment, $tracking));

        return ['status' => $tracked->status?->value, 'said' => $tracked->said, 'fee' => $tracked->fee];
    }

    public function cancel(int $courierId, string $consignment, ?string $tracking): bool
    {
        $account = $this->account($courierId);

        return $this->shipments->driver($account->courier)->cancel($account, $this->parcel($account, $consignment, $tracking));
    }

    public function moneyAccount(int $courierId): ?array
    {
        $method = CourierAccount::query()->with('paymentMethod')->find($courierId)?->paymentMethod;

        if ($method === null) {
            return null;
        }

        $account = app(CardClearing::class)->accountFor($method) ?? (int) $method->account_id;

        return $account > 0 ? ['account_id' => $account, 'instrument' => (string) $method->code] : null;
    }

    private function account(int $courierId, bool $activeOnly = false): CourierAccount
    {
        $account = CourierAccount::query()->whereIn('courier', CourierAccount::OUTSIDE)->find($courierId);

        if ($account === null || ($activeOnly && (! $account->is_active || ! $this->commerceIsOn()))) {
            throw ValidationException::withMessages(['courier_id' => __('commerce::shipment.refuse.courier_off')]);
        }

        return $account;
    }

    private function parcel(CourierAccount $account, string $consignment, ?string $tracking): Shipment
    {
        return (new Shipment)->forceFill(['company_id' => $account->company_id, 'courier_id' => $account->id, 'courier' => $account->courier,
            'consignment_id' => $consignment, 'tracking_code' => $tracking, 'status' => ShipmentStatus::BOOKED->value]);
    }

    private function commerceIsOn(): bool
    {
        $module = $this->modules->get('commerce');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module);
    }
}
