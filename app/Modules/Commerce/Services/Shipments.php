<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Couriers\Courier;
use App\Modules\Commerce\Couriers\OwnRiders;
use App\Modules\Commerce\Couriers\Pathao;
use App\Modules\Commerce\Couriers\Redx;
use App\Modules\Commerce\Couriers\Steadfast;
use App\Modules\Commerce\Couriers\Tracked;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\ShipmentEvent;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\CardClearing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * কুরিয়ারে পার্সেল — D4 (20 Dec 2026): বুক করা, ধাপ জানা, ক্যাশ অন ডেলিভারির টাকা খাতায়।
 *
 * ⓘ ধাপ: অর্ডার "তৈরি" → [[book()]] (কুরিয়ার নম্বর দেয়, অর্ডার "হাতে দেওয়া") → কুরিয়ারের খবর বা কর্মীর "দেখো" → [[refresh()]]।
 * ⛔ খবর বিশ্বাস নয়: webhook কেবল ডাকে, ধাপ আসে কুরিয়ারের সার্ভার থেকে ([[Courier::track()]])। শেষ ধাপ আর বদলায় না।
 * ⛔ এক ইঞ্জিন, হিসাব চালু থাকলে: পৌঁছালে COD-এর রসিদ — অনলাইন পেমেন্টের হুবহু পথ ([[OnlinePayments::book()]]): ডেবিট কুরিয়ারের
 *    পদ্ধতির clearing খাত, ক্রেডিট গ্রাহকের পাওনা, বিক্রয় আদেশের বিপরীতে, উৎস কাউন্টার, নম্বর = কুরিয়ারের পার্সেল নম্বর।
 *    কুরিয়ার টাকা দিলে settlement মিলানো আর সই [[CardSettlements]]-এ — কুরিয়ারের চার্জ সেখানে fee।
 * ⓘ আংশিক পৌঁছালে কত টাকা উঠল কুরিয়ারের সার্ভার নিশ্চিত বলে না — কর্মী লেখেন ([[recordCollected()]]), তারপর রসিদ।
 * ⓘ ফেরত আসা মাল গুদামে তোলা বিক্রয়-ফেরতের নিজের পর্দায় — এখানে মজুদ বদলায় না।
 */
final class Shipments
{
    public function __construct(
        private readonly OnlineOrders $orders,
        private readonly OnlinePayments $payments,
        private readonly OnlineMoneyBooks $books,
        private readonly Webhooks $hooks,
    ) {}

    public function driver(string $courier): Courier
    {
        return match ($courier) {
            'pathao' => app(Pathao::class),
            'steadfast' => app(Steadfast::class),
            'redx' => app(Redx::class),
            // ⭐ D7 — নিজের রাইডার
            'own' => app(OwnRiders::class),
            default => throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.no_courier')]),
        };
    }

    public function book(OnlineOrder $order, CourierAccount $account, ?DeliveryZone $zone, int $weightGrams, ?string $note): Shipment
    {
        // ⓘ একই অর্ডারে দুই ক্লিক — কুরিয়ারে দুটো পার্সেল যেন না হয়
        $lock = Cache::lock('commerce.ship.'.$order->id, 60);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.busy')]);
        }

        try {
            $order = OnlineOrder::query()->with('salesOrder')->findOrFail($order->id);
            $this->assertShippable($order, $account);

            $cod = $order->pay_mode === OnlineOrder::COD ? $this->payments->due($order) : '0';
            $tries = Shipment::query()->where('online_order_id', $order->id)->count();
            $invoice = (string) $order->salesOrder?->document_no.($tries > 0 ? '-'.($tries + 1) : '');

            // ⓘ কুরিয়ারের সাথে কথা লেনদেনের বাইরে — নেটওয়ার্কের দেরিতে সারি আটকে থাকে না
            // Gap 80: the shop's own keys at this courier, if it has them
            $booked = $this->driver($account->courier)->book($account->forShop((int) $order->storefront_id), [
                'invoice' => $invoice,
                'name' => (string) ($order->ship_name ?: ($order->customer?->name() ?? '-')),
                'phone' => (string) $order->ship_phone,
                'address' => trim((string) $order->ship_address.($order->ship_area ? ', '.$order->ship_area : '')),
                'cod' => $cod,
                'weight_grams' => max(1, $weightGrams),
                'note' => $note,
                'items' => (int) $order->salesOrder?->lines()->count(),
            ], $zone);

            return DB::transaction(function () use ($order, $account, $zone, $weightGrams, $cod, $booked) {
                $shipment = Shipment::query()->create([
                    'company_id' => CompanyContext::id(),
                    'online_order_id' => $order->id,
                    'courier_id' => $account->id,
                    'zone_id' => $zone?->id,
                    'courier' => $account->courier,
                    'consignment_id' => $booked->consignmentId,
                    'tracking_code' => $booked->trackingCode,
                    'status' => ShipmentStatus::BOOKED,
                    'cod_amount' => $cod,
                    'courier_fee' => $booked->fee,
                    'weight_grams' => $weightGrams,
                    'created_by' => auth()->id(),
                ]);

                $this->event($shipment, ShipmentStatus::BOOKED, null, 'book', $booked->raw);

                // ⓘ কুরিয়ারের হাতে = অর্ডার "হাতে দেওয়া" — অর্ডারের নিজের পথে (আগাম টাকা না এলে সেখানেই আটকায়)
                $this->orders->handOver($order);

                return $shipment;
            });
        } finally {
            $lock->release();
        }
    }

    /**
     * ⭐ গ্যাপ ৭৫ — কুরিয়ারের নিজের পোর্টালে আগেই বুক করা পার্সেল (ট্র্যাকিং CSV থেকে): কুরিয়ারকে আবার ডাকা নয়, কেবল লেখা।
     * ⛔ [[book()]]-এর সব পাহারা একই (ধাপ, আটকানো, আগাম টাকা, ঠিকানা, খোলা পার্সেল); একই কুরিয়ারে একই নম্বর দুবার নয়।
     */
    public function recordBooked(OnlineOrder $order, CourierAccount $account, string $tracking, ?string $consignment = null): Shipment
    {
        $lock = Cache::lock('commerce.ship.'.$order->id, 60);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.busy')]);
        }

        try {
            return DB::transaction(function () use ($order, $account, $tracking, $consignment): Shipment {
                $order = OnlineOrder::query()->with('salesOrder')->lockForUpdate()->findOrFail($order->id);
                $this->assertShippable($order, $account);
                $consignment = $consignment ?: $tracking;

                if (Shipment::query()->where('courier_id', $account->id)
                    ->where(fn ($q) => $q->where('consignment_id', $consignment)->orWhere('tracking_code', $tracking))->exists()) {
                    throw ValidationException::withMessages(['courier' => __('commerce::order_queue.tracking_used', ['code' => $tracking])]);
                }

                $shipment = Shipment::query()->create([
                    'company_id' => CompanyContext::id(),
                    'online_order_id' => $order->id,
                    'courier_id' => $account->id,
                    'zone_id' => $order->zone_id,
                    'courier' => $account->courier,
                    'consignment_id' => $consignment,
                    'tracking_code' => $tracking,
                    'status' => ShipmentStatus::BOOKED,
                    'cod_amount' => $order->pay_mode === OnlineOrder::COD ? $this->payments->due($order) : '0',
                    'created_by' => auth()->id(),
                ]);

                $this->event($shipment, ShipmentStatus::BOOKED, null, 'csv', []);
                $this->orders->handOver($order);

                return $shipment;
            });
        } finally {
            $lock->release();
        }
    }

    /** ⓘ কুরিয়ারের সার্ভারে ধাপ জিজ্ঞেস — webhook আর কর্মীর "দেখো" দুটোই এখানে */
    public function refresh(Shipment $shipment, string $via = 'check'): Shipment
    {
        $account = CourierAccount::query()->findOrFail($shipment->courier_id)
            ->forShop(($sid = $shipment->order()->value('storefront_id')) !== null ? (int) $sid : null);

        try {
            $tracked = $this->driver($shipment->courier)->track($account, $shipment);
        } catch (Throwable $e) {
            report($e);
            $tracked = new Tracked(null, null);
        }

        return $this->apply($shipment, $tracked, $via);
    }

    public function apply(Shipment $shipment, Tracked $tracked, string $via): Shipment
    {
        [$fresh, $changed] = DB::transaction(function () use ($shipment, $tracked, $via) {
            $fresh = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);
            $fresh->checked_at = now();

            if ($tracked->fee !== null) {
                $fresh->courier_fee = $tracked->fee;
            }

            $next = $tracked->status;

            // ⛔ অচেনা উত্তর, একই ধাপ, বা শেষ ধাপের পরে কোনো খবর — ধাপ বদলায় না
            if ($next === null || $next === $fresh->status || $fresh->status->isFinal()) {
                $fresh->save();

                return [$fresh, false];
            }

            $fresh->status = $next;

            if ($next->reachedBuyer()) {
                $fresh->delivered_at = now();
            }

            // ⓘ পুরো পৌঁছালে COD-এর পুরো অঙ্ক উঠেছে; আংশিকে কর্মী লেখেন
            if ($next === ShipmentStatus::DELIVERED) {
                $fresh->collected = $fresh->cod_amount;
            }

            $fresh->save();
            $this->event($fresh, $next, $tracked->said, $via, $tracked->raw);
            $this->markPaidIfCovered($fresh);

            return [$fresh, true];
        });

        if ($changed) {
            $this->bookCod($fresh);
            $this->hooks->tell(OnlineOrder::query()->findOrFail($fresh->online_order_id), 'shipment.'.$fresh->status->value);
        }

        return $fresh;
    }

    /** ⓘ আংশিক পৌঁছানো — কুরিয়ার কত টাকা তুলেছে, কর্মী লেখেন; ⛔ একবারই, আর COD-এর অঙ্কের বেশি নয় */
    public function recordCollected(Shipment $shipment, string $amount): Shipment
    {
        $fresh = DB::transaction(function () use ($shipment, $amount) {
            $fresh = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            if ($fresh->status !== ShipmentStatus::PARTIAL || $fresh->cod_voucher_id !== null || bccomp((string) $fresh->collected, '0', 4) > 0) {
                throw ValidationException::withMessages(['collected' => __('commerce::shipment.refuse.not_partial')]);
            }

            if (bccomp($amount, '0', 4) <= 0 || bccomp($amount, (string) $fresh->cod_amount, 4) > 0) {
                throw ValidationException::withMessages(['collected' => __('commerce::shipment.refuse.collected_range', ['max' => $fresh->cod_amount])]);
            }

            $fresh->update(['collected' => $amount]);
            $this->event($fresh, ShipmentStatus::PARTIAL, 'collected '.$amount, 'staff', []);
            $this->markPaidIfCovered($fresh);

            return $fresh;
        });

        $this->bookCod($fresh);

        return $fresh;
    }

    /**
     * ⓘ হিসাব চালু থাকলে COD-এর রসিদ — একবারই; ব্যর্থ হলে পার্সেলে কারণ থাকে, কর্মী পরে আবার চালান।
     */
    public function bookCod(Shipment $shipment): ?Model
    {
        if ($shipment->cod_voucher_id !== null || bccomp((string) $shipment->collected, '0', 4) <= 0 || ! $this->payments->booksAreOn()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($shipment) {
                $fresh = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

                if ($fresh->cod_voucher_id !== null) {
                    return null;
                }

                $order = OnlineOrder::query()->with('salesOrder')->findOrFail($fresh->online_order_id);
                $method = CourierAccount::query()->with('paymentMethod')->findOrFail($fresh->courier_id)->paymentMethod;
                $so = $order->salesOrder;

                if ($method === null || $so === null) {
                    throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.no_method')]);
                }

                $money = app(CardClearing::class)->accountFor($method);

                if ($money === null) {
                    $money = (int) $method->account_id;
                    $this->books->assertMoneyAccount($money);
                }

                $narration = __('commerce::shipment.narration', ['no' => $so->document_no, 'courier' => $fresh->courier, 'ref' => $fresh->consignment_id]);

                $voucher = $this->books->receipt([
                    'trx_date' => ($fresh->delivered_at ?? now())->toDateString(),
                    'branch_id' => $so->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $order->customer_id,
                    'instrument' => $method->code,
                    'instrument_no' => $fresh->consignment_id,
                    'against_type' => SalesOrder::drillSourceType(),
                    'against_id' => $so->id,
                ], $money, (string) $fresh->collected, $narration);

                $fresh->update(['cod_voucher_id' => $voucher->id, 'books_note' => null]);

                return $voucher;
            });
        } catch (Throwable $e) {
            report($e);
            $shipment->forceFill(['books_note' => mb_substr('books: '.$e->getMessage(), 0, 255)])->saveQuietly();

            return null;
        }
    }

    /** ⓘ webhook — কুরিয়ারের নম্বর থেকে পার্সেল, তারপর সার্ভারে আবার জিজ্ঞেস; অচেনা নম্বর নীরবে বাদ */
    public function heard(CourierAccount $account, string $consignmentId): ?Shipment
    {
        $shipment = Shipment::query()->where('courier_id', $account->id)->where('consignment_id', $consignmentId)->first();

        return $shipment === null ? null : $this->refresh($shipment, 'hook');
    }

    private function assertShippable(OnlineOrder $order, CourierAccount $account): void
    {
        if (! $account->is_active) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.courier_off')]);
        }

        if ($order->fulfilment !== Fulfilment::DELIVERY) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.not_delivery')]);
        }

        if ($order->status !== OnlineOrderStatus::READY) {
            throw ValidationException::withMessages(['courier' => __('commerce::order.refuse.wrong_step')]);
        }

        // ⛔ গ্যাপ ২৯ — আটকানো অর্ডারের পার্সেল বুক হয় না ([[OrderHolds]])
        if ($order->held_at !== null) {
            throw ValidationException::withMessages(['courier' => __('commerce::order_hold.refuse.held', ['reason' => (string) $order->hold_reason])]);
        }

        if ($order->pay_mode === OnlineOrder::PREPAID && $order->payment_state !== 'paid') {
            throw ValidationException::withMessages(['courier' => __('commerce::order.refuse.not_paid_yet')]);
        }

        if (blank($order->ship_phone) || blank($order->ship_address)) {
            throw ValidationException::withMessages(['courier' => __('commerce::order.refuse.no_address')]);
        }

        $open = Shipment::query()->where('online_order_id', $order->id)
            ->whereNotIn('status', [ShipmentStatus::CANCELLED->value, ShipmentStatus::RETURNED->value])->exists();

        if ($open) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.already_booked')]);
        }
    }

    /** ⓘ COD উঠে বাকি শূন্য হলে অর্ডার "পরিশোধিত" — বাকির হিসাব [[OnlinePayments::due()]]-এ, পার্সেলের তোলা টাকাসহ */
    private function markPaidIfCovered(Shipment $shipment): void
    {
        $order = OnlineOrder::query()->lockForUpdate()->findOrFail($shipment->online_order_id);

        if ($order->payment_state !== 'paid' && bccomp($this->payments->due($order), '0', 4) <= 0) {
            $order->update(['payment_state' => 'paid']);
        }
    }

    /** @param array<string, mixed> $raw */
    private function event(Shipment $shipment, ShipmentStatus $status, ?string $said, string $via, array $raw): void
    {
        ShipmentEvent::query()->create([
            'company_id' => $shipment->company_id,
            'shipment_id' => $shipment->id,
            'status' => $status->value,
            'said' => $said !== null ? mb_substr($said, 0, 80) : null,
            'via' => $via,
            'raw' => $this->clean($raw),
        ]);
    }

    /**
     * ⓘ খবরের ঘরগুলো রাখা হয়, ক্রেতার ফোন-ঠিকানা আর টোকেন বাদ।
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function clean(array $raw): array
    {
        $drop = ['token', 'access_token', 'secret', 'password', 'recipient_phone', 'customer_phone', 'recipient_address', 'customer_address'];

        return array_filter($raw, fn ($v, $k) => ! in_array(mb_strtolower((string) $k), $drop, true) && (is_scalar($v) || $v === null), ARRAY_FILTER_USE_BOTH);
    }
}
