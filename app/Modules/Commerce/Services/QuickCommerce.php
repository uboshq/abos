<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\ListFilter\FindBox;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Couriers\OwnRiders;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Hub;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Rider;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D7 (29 Dec 2026) — কুইক কমার্স: হাব/ডার্ক স্টোর, তোলার সারি, নিজের রাইডার আর তাদের পাওনা।
 *
 * ⓘ ধাপ: অর্ডার (এলাকা হাবের, হাব খোলা, ভিড় সীমার নিচে) → হাবের গুদাম আগে, কথা দেওয়া সময় ([[hubFor()]], [[OnlineOrders::place()]])
 *    → তোলা শুরু/শেষ ([[startPick()]], [[donePick()]] = অর্ডার "তৈরি") → রাইডার বাছা ([[dispatch()]] = পার্সেল, courier own)
 *    → রাইডারের ধাপ ([[step()]]) → পার্সেলের ধাপ কুরিয়ারের একই ইঞ্জিনে, পৌঁছালে COD-এর রসিদ সেখানে।
 * ⛔ নতুন মজুদ, বিল বা রসিদের পথ নেই — বিক্রয় আদেশ, অর্ডারের ধাপ আর [[Shipments]] যা করে তাই।
 * ⓘ রাইডারের পাওনা: প্রতি সফল ডেলিভারিতে রাইডারের ঠিক করা অঙ্ক; টাকা দেওয়া হিসাবের নিজের পেমেন্ট ভাউচারে, এখানে কেবল "দেওয়া হলো" + নম্বর।
 */
final class QuickCommerce
{
    public function __construct(private readonly OnlineOrders $orders, private readonly Shipments $shipments) {}

    /** ⓘ এই ঠিকানায় মিনিটে পৌঁছানো যায় এমন হাব — না থাকলে null, অর্ডার আগের মতোই চলে */
    public function hubFor(Storefront $shop, ?string $area, ?CarbonInterface $at = null): ?Hub
    {
        if (Hub::key($area) === '') {
            return null;
        }

        $at ??= now();

        foreach (Hub::query()->where('storefront_id', $shop->id)->where('is_active', true)->orderBy('promise_minutes')->orderBy('id')->get() as $hub) {
            if ($hub->serves($area) && $hub->isOpenAt($at) && ! $this->isFull($hub)) {
                return $hub;
            }
        }

        return null;
    }

    public function isFull(Hub $hub): bool
    {
        return $hub->max_open > 0 && $this->openCount($hub) >= $hub->max_open;
    }

    public function openCount(Hub $hub): int
    {
        return OnlineOrder::query()->where('hub_id', $hub->id)
            ->whereIn('status', [OnlineOrderStatus::PLACED->value, OnlineOrderStatus::READY->value])->count();
    }

    /** @return Collection<int, OnlineOrder> তোলার সারি — কথা দেওয়া সময় আগে */
    public function queue(?int $hubId = null): Collection
    {
        return OnlineOrder::query()->with(['hub', 'salesOrder.lines.product', 'customer'])
            ->whereIn('hub_id', $this->hubIds($hubId))
            ->whereIn('status', [OnlineOrderStatus::PLACED->value, OnlineOrderStatus::READY->value])
            ->tap(fn ($q) => FindBox::offer($q, ['salesOrder', 'customer', 'hub']))
            ->orderBy('promised_at')->orderBy('id')->limit(200)->get();
    }

    /** @return Collection<int, RiderRun> রাস্তায় থাকা যাত্রা */
    public function onTheRoad(?int $hubId = null): Collection
    {
        return RiderRun::query()->with(['rider', 'order.salesOrder', 'shipment'])
            ->whereIn('status', RiderRun::OPEN)
            ->whereHas('order', fn ($q) => $q->whereIn('hub_id', $this->hubIds($hubId)))
            ->orderBy('id')->limit(200)->get();
    }

    /** @return list<int> উপরে বাছা শাখার দোকানের হাব */
    public function hubIds(?int $hubId = null): array
    {
        return Hub::query()
            ->whereIn('storefront_id', Storefront::query()->inViewedBranch()->select('id'))
            ->when($hubId, fn ($q, $id) => $q->whereKey($id))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function startPick(OnlineOrder $order, int $userId): OnlineOrder
    {
        return DB::transaction(function () use ($order, $userId) {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertHubOrder($fresh, OnlineOrderStatus::PLACED);

            if ($fresh->pick_started_at !== null) {
                throw ValidationException::withMessages(['pick' => __('commerce::quick.refuse.already_picking')]);
            }

            $fresh->update(['pick_started_at' => now(), 'picked_by' => $userId]);

            return $fresh;
        });
    }

    /** ⓘ তোলা শেষ = অর্ডার "তৈরি" — অর্ডারের নিজের পথে (আগাম টাকা না এলে সেখানেই আটকায়) */
    public function donePick(OnlineOrder $order, int $userId): OnlineOrder
    {
        return DB::transaction(function () use ($order, $userId) {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertHubOrder($fresh, OnlineOrderStatus::PLACED);
            $fresh->update(['pick_started_at' => $fresh->pick_started_at ?? now(), 'picked_at' => now(), 'picked_by' => $fresh->picked_by ?? $userId]);

            return $this->orders->markReady($fresh);
        });
    }

    /** ⓘ রাইডারের হাতে — পার্সেল কুরিয়ারের একই ইঞ্জিনে (courier own), অর্ডার "হাতে দেওয়া" সেখানেই */
    public function dispatch(OnlineOrder $order, Rider $rider, int $userId): RiderRun
    {
        $order = OnlineOrder::query()->findOrFail($order->id);
        $this->assertHubOrder($order, OnlineOrderStatus::READY);

        if (! $rider->is_active || ($rider->hub_id !== null && (int) $rider->hub_id !== (int) $order->hub_id)) {
            throw ValidationException::withMessages(['rider_id' => __('commerce::quick.refuse.rider_not_here')]);
        }

        if (RiderRun::query()->where('online_order_id', $order->id)->whereIn('status', RiderRun::OPEN)->exists()) {
            throw ValidationException::withMessages(['rider_id' => __('commerce::quick.refuse.already_out')]);
        }

        $account = CourierAccount::query()->where('courier', 'own')->where('is_active', true)->first();

        if ($account === null) {
            throw ValidationException::withMessages(['rider_id' => __('commerce::quick.refuse.no_own_courier')]);
        }

        $zone = $order->zone_id !== null ? DeliveryZone::query()->find($order->zone_id) : null;
        $shipment = OwnRiders::dispatching(fn () => $this->shipments->book($order, $account, $zone, 1, null));

        return RiderRun::query()->create([
            'company_id' => CompanyContext::id(),
            'rider_id' => $rider->id,
            'online_order_id' => $order->id,
            'shipment_id' => $shipment->id,
            'status' => RiderRun::ASSIGNED,
            'created_by' => $userId,
        ]);
    }

    /**
     * ⓘ রাইডারের ধাপ: assigned → out → delivered | failed (assigned থেকেও failed)। শেষ ধাপ আর বদলায় না।
     * ⓘ পৌঁছালে রাইডারের পাওনা ধরা হয়; তারপর পার্সেলের ধাপ ইঞ্জিনে ([[Shipments::refresh()]]) — COD-এর রসিদ সেখান থেকে।
     */
    public function step(RiderRun $run, string $to, ?string $note): RiderRun
    {
        $allowed = [RiderRun::ASSIGNED => [RiderRun::OUT, RiderRun::FAILED], RiderRun::OUT => [RiderRun::DELIVERED, RiderRun::FAILED]];

        $fresh = DB::transaction(function () use ($run, $to, $note, $allowed) {
            $fresh = RiderRun::query()->with('rider')->lockForUpdate()->findOrFail($run->id);

            if (! in_array($to, $allowed[$fresh->status] ?? [], true)) {
                throw ValidationException::withMessages(['step' => __('commerce::quick.refuse.wrong_step')]);
            }

            if ($to === RiderRun::FAILED && blank($note)) {
                throw ValidationException::withMessages(['note' => __('commerce::quick.refuse.why_failed')]);
            }

            $fresh->update([
                'status' => $to,
                'note' => filled($note) ? mb_substr((string) $note, 0, 255) : $fresh->note,
                'out_at' => $to === RiderRun::OUT ? now() : $fresh->out_at,
                'done_at' => in_array($to, [RiderRun::DELIVERED, RiderRun::FAILED], true) ? now() : null,
                'pay' => $to === RiderRun::DELIVERED ? (string) $fresh->rider->pay_per_drop : '0',
            ]);

            return $fresh;
        });

        if ($fresh->shipment_id !== null && $fresh->shipment !== null) {
            $this->shipments->refresh($fresh->shipment, 'rider');
        }

        return $fresh->refresh();
    }

    /**
     * ⓘ রাইডারের পাওনা আর হাতে থাকা COD — এখনো "দেওয়া হলো" না হওয়া সফল যাত্রা।
     *
     * @return list<object{rider_id: int, drops: int, pay: string, cash: string}>
     */
    public function paySheet(): array
    {
        return DB::table('commerce_rider_runs as r')
            ->leftJoin('commerce_shipments as s', 's.id', '=', 'r.shipment_id')
            ->where('r.company_id', CompanyContext::id())
            ->where('r.status', RiderRun::DELIVERED)->whereNull('r.settled_at')
            ->selectRaw('r.rider_id, COUNT(*) as drops, SUM(r.pay) as pay, COALESCE(SUM(s.collected), 0) as cash')
            ->groupBy('r.rider_id')->get()->all();
    }

    /** ⓘ পাওনা দেওয়া হলো — হিসাবের পেমেন্ট ভাউচারের নম্বর লিখে; সব না-দেওয়া সফল যাত্রা একসাথে */
    public function settle(Rider $rider, string $ref, int $userId): int
    {
        return RiderRun::query()->where('rider_id', $rider->id)->where('status', RiderRun::DELIVERED)->whereNull('settled_at')
            ->update(['settled_at' => now(), 'settled_ref' => mb_substr($ref, 0, 60), 'settled_by' => $userId, 'updated_at' => now()]);
    }

    private function assertHubOrder(OnlineOrder $order, OnlineOrderStatus $step): void
    {
        if ($order->hub_id === null || $order->fulfilment !== Fulfilment::DELIVERY || ! in_array((int) $order->hub_id, $this->hubIds(), true)) {
            throw ValidationException::withMessages(['order' => __('commerce::quick.refuse.not_hub_order')]);
        }

        if ($order->status !== $step) {
            throw ValidationException::withMessages(['order' => __('commerce::order.refuse.wrong_step')]);
        }

        // ⛔ গ্যাপ ২৯-এর রিভিউ — আটকানো অর্ডারে তোলা শুরু, শেষ বা রাইডারে পাঠানো নয় ([[OrderHolds]])
        if ($order->held_at !== null) {
            throw ValidationException::withMessages(['order' => __('commerce::order_hold.refuse.held', ['reason' => (string) $order->hold_reason])]);
        }
    }
}
