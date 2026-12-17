<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Models\SubscriptionLine;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন: একই পণ্য নিয়মিত।
 *
 * ── ⛔ এক ইঞ্জিন ────────────────────────────────────────────────
 * - প্রতিবারের অর্ডার [[OnlineOrders::place()]]-এ — দাম সেদিনের তাক থেকে, মজুদ, বাকির সীমা, পাইকারি দাম, ডেলিভারি চার্জ সব সেখানকার নিয়মে।
 *   এখানে দাম বা মজুদের কোনো আলাদা হিসাব নেই।
 * - ক্রেতাকে খবর কোম্পানির SMS সারিতে ([[SmsOutboxService]]) — পেমেন্ট লিংকসহ।
 *
 * ⛔ এক দিনে এক সাবস্ক্রিপশনের একটাই অর্ডার — সারিতে তালা আর `last_run_on` (রাতের কাজ দুবার চললেও)।
 * ⛔ না বসলে (মাল নেই, সীমা, পণ্য আর বিক্রিতে নেই) পরদিন আবার; টানা [[Subscription::MAX_FAILS]] বার না হলে থামে, ক্রেতাকে SMS।
 */
final class Subscriptions
{
    public function __construct(
        private readonly OnlineOrders $orders,
        private readonly SmsOutboxService $sms,
    ) {}

    /**
     * চেকআউটে প্রথম অর্ডারের পরে — পরের অর্ডার আজ থেকে `$every` দিন পরে।
     *
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    public function start(Storefront $shop, Customer $customer, OnlineOrder $first, int $every, array $lines): Subscription
    {
        if (! in_array($every, Subscription::EVERY, true)) {
            throw ValidationException::withMessages(['repeat_every' => __('commerce::subscription.refuse.every')]);
        }

        $merged = [];

        foreach ($lines as $l) {
            if (bccomp((string) $l['qty'], '0', 4) > 0) {
                $merged[(int) $l['product_id']] = bcadd($merged[(int) $l['product_id']] ?? '0', (string) $l['qty'], 4);
            }
        }

        return DB::transaction(function () use ($shop, $customer, $first, $every, $merged): Subscription {
            $sub = Subscription::query()->create([
                'company_id' => CompanyContext::id(),
                'storefront_id' => $shop->id,
                'customer_id' => $customer->id,
                'every_days' => $every,
                'next_on' => today()->addDays($every),
                'fulfilment' => $first->fulfilment->value,
                'pay_mode' => $first->pay_mode,
                'ship_name' => $first->ship_name,
                'ship_phone' => $first->ship_phone,
                'ship_address' => $first->ship_address,
                'ship_area' => $first->ship_area,
                'status' => Subscription::ACTIVE,
                'last_order_id' => $first->id,
                'last_run_on' => today(),
            ]);

            foreach ($merged as $productId => $qty) {
                SubscriptionLine::query()->create(['subscription_id' => $sub->id, 'product_id' => $productId, 'qty' => $qty]);
            }

            return $sub;
        });
    }

    /** ⓘ এই কোম্পানির আজকের বা আগের পাওনা সাবস্ক্রিপশন — রাতের কাজ কোম্পানি ধরে ডাকে; ফেরত: [বসেছে, বসেনি] */
    public function runDue(): array
    {
        $placed = 0;
        $failed = 0;

        $ids = Subscription::query()->where('status', Subscription::ACTIVE)->whereDate('next_on', '<=', today())->orderBy('id')->limit(500)->pluck('id');

        foreach ($ids as $id) {
            $this->runOne((int) $id) ? $placed++ : $failed++;
        }

        return [$placed, $failed];
    }

    public function runOne(int $id): bool
    {
        $result = null;
        $error = null;

        DB::transaction(function () use ($id, &$result, &$error): void {
            $sub = Subscription::query()->with(['lines', 'storefront', 'customer'])->lockForUpdate()->find($id);

            // ⛔ আজ আগেই চলেছে, বা থেমেছে, বা এখনো দিন আসেনি — কিছু না
            if ($sub === null || $sub->status !== Subscription::ACTIVE || $sub->next_on->isAfter(today()) || $sub->last_run_on?->isSameDay(today())) {
                return;
            }

            $sub->last_run_on = today();

            try {
                // ⭐ E9 — দোকান পরে সীমা বসালে পরের অর্ডারও সেই নিয়মে; না মিললে আগের মতো ভুল গোনা হয় ([[OrderLimits]])
                app(OrderLimits::class)->check($sub->storefront, $sub->lines->map(fn (SubscriptionLine $l) => ['product_id' => (int) $l->product_id, 'qty' => (string) $l->qty]));
                $order = DB::transaction(fn () => $this->orders->place($sub->storefront, [
                    'customer_id' => $sub->customer_id,
                    'fulfilment' => $sub->fulfilment,
                    'channel' => 'web',
                    'ship_name' => $sub->ship_name,
                    'ship_phone' => $sub->ship_phone,
                    'ship_address' => $sub->ship_address,
                    'ship_area' => $sub->ship_area,
                    'pickup_branch_id' => $sub->fulfilment === 'pickup' ? (int) $sub->storefront->branch_id : null,
                    'pay_mode' => $sub->pay_mode,
                    'note' => __('commerce::subscription.order_note', ['id' => $sub->id]),
                ], $sub->lines->map(fn (SubscriptionLine $l) => ['product_id' => (int) $l->product_id, 'qty' => (string) $l->qty])->all()));

                $sub->fill(['last_order_id' => $order->id, 'next_on' => today()->addDays($sub->every_days), 'fails' => 0, 'last_error' => null])->save();
                $result = [$sub, $order];
            } catch (ValidationException $e) {
                $error = mb_substr(collect($e->errors())->flatten()->first() ?? 'refused', 0, 255);
            } catch (Throwable $e) {
                report($e);
                $error = 'error';
            }

            if ($error !== null) {
                $sub->fails++;
                $sub->last_error = $error;
                $sub->next_on = today()->addDay();

                if ($sub->fails >= Subscription::MAX_FAILS) {
                    $sub->status = Subscription::PAUSED;
                }

                $sub->save();
                $result = [$sub, null];
            }
        });

        if ($result === null) {
            return false;
        }

        [$sub, $order] = $result;
        $this->tell($sub, $order);

        return $order !== null;
    }

    public function pause(Subscription $sub): void
    {
        $this->move($sub, [Subscription::ACTIVE], ['status' => Subscription::PAUSED]);
    }

    public function resume(Subscription $sub): void
    {
        // ⓘ আবার চালু হলে গোনা নতুন করে; আগের দিন পেরিয়ে গেলে কাল থেকে
        $next = $sub->next_on->isAfter(today()) ? $sub->next_on : today()->addDay();
        $this->move($sub, [Subscription::PAUSED], ['status' => Subscription::ACTIVE, 'fails' => 0, 'last_error' => null, 'next_on' => $next]);
    }

    public function skip(Subscription $sub): void
    {
        $this->move($sub, [Subscription::ACTIVE], ['next_on' => $sub->next_on->copy()->addDays($sub->every_days)]);
    }

    public function cancel(Subscription $sub): void
    {
        $this->move($sub, [Subscription::ACTIVE, Subscription::PAUSED], ['status' => Subscription::CANCELLED]);
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $set
     */
    private function move(Subscription $sub, array $from, array $set): void
    {
        DB::transaction(function () use ($sub, $from, $set): void {
            $fresh = Subscription::query()->lockForUpdate()->findOrFail($sub->id);

            if (! in_array($fresh->status, $from, true)) {
                throw ValidationException::withMessages(['subscription' => __('commerce::subscription.refuse.state')]);
            }

            $fresh->fill($set)->save();
            $sub->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    private function tell(Subscription $sub, ?OnlineOrder $order): void
    {
        $phone = (string) ($sub->customer?->phone ?? $sub->ship_phone ?? '');

        if ($phone === '') {
            return;
        }

        $shop = $sub->storefront?->name() ?? '';

        if ($order !== null) {
            $this->sms->queue($phone, __('commerce::subscription.sms_placed', ['shop' => $shop, 'link' => $this->orders->payLink($order)]), 'commerce_subscription', $sub->id);
        } elseif ($sub->status === Subscription::PAUSED) {
            $this->sms->queue($phone, __('commerce::subscription.sms_paused', ['shop' => $shop]), 'commerce_subscription', $sub->id);
        }
    }
}
