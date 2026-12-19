<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Contracts\SalesOffers;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Notifications\CartReminderMail;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * ⭐ D5জ (25 Dec 2026) — ফেলে যাওয়া কার্টের মনে করানো।
 *
 * ── ⛔ সম্মতি ───────────────────────────────────────────────────
 * - ক্রেতার নিজের টিক ("অর্ডার না হলে মনে করিয়ে দিন", শুরুতে খালি) ছাড়া কিছুই যায় না।
 * - সম্মতির খাতা (CRM, [[CustomerConsent]]) "না" বললে কিছুই যায় না — টিক থাকলেও।
 * - প্রতিটা বার্তায় থামানোর লিংক; থামালে আর নয়।
 * - Gap 76: the shop's own switch (`cart_reminders`, default off) — off sends nothing, the tick is not even asked.
 *
 * ── ⛔ কতবার ───────────────────────────────────────────────────
 * - দিনে একবার (`last_reminded_on`), সব মিলিয়ে [[Cart::MAX_REMINDERS]] বার, কার্ট [[Cart::KEEP_DAYS]] দিন পর্যন্ত।
 * - সেই ফোনে এই দোকানে কার্টের পরে অর্ডার হলে থামে (converted) — পাঠানোর ঠিক আগে আবার দেখা হয়।
 *
 * ── ⭐ E6 — ধাপে ধাপে ──────────────────────────────────────────
 * - দোকান চাইলে নিজের ধাপ দেয় ([[Storefront::cartSteps()]]): প্রতিটা আগেরটার কত ঘণ্টা পরে; তখন দিনে-একবারের বাঁধন নেই, ধাপের সংখ্যাই সীমা।
 * - ⛔ শেষ ধাপে কুপন কেবল দোকানে বাছা, Promotion-এর আগে থেকে সই-করা চালু কুপন ([[SalesOffers::shareableCoupons()]]) —
 *   পাঠানোর ঠিক আগে আবার দেখা; না খাটলে কুপন ছাড়াই যায়। কমার্স কোনো ছাড় বানায় না, খাটায়ও না: কোডটা অর্ডারে লেখা থাকে, বিলে Sales খাটায়।
 *
 * ⓘ পাঠানো কোম্পানির নিজের SMS সারিতে ([[SmsOutboxService]]); গ্রাহকের মেইল থাকলে মেইলও (সারিতে, ShouldQueue)।
 */
final class CartReminders
{
    public function __construct(
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
        private readonly SalesOffers $offers,
    ) {}

    /**
     * চেকআউটে অর্ডার বসার আগে — একই ফোনের খোলা কার্ট হালনাগাদ, নইলে নতুন।
     *
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    public function capture(Storefront $shop, string $phone, ?string $name, array $lines, bool $consent, ?int $customerId): ?Cart
    {
        $needle = DuplicateGuard::normalisePhone($phone);
        $lines = array_values(array_filter($lines, fn (array $l) => bccomp((string) $l['qty'], '0', 4) > 0));

        if (strlen($needle) < 9 || $lines === []) {
            return null;
        }

        return DB::transaction(function () use ($shop, $phone, $needle, $name, $lines, $consent, $customerId): Cart {
            $cart = Cart::query()->where('storefront_id', $shop->id)->where('phone_key', $needle)->where('status', Cart::OPEN)->lockForUpdate()->first();

            $data = ['name' => $name !== null ? mb_substr($name, 0, 120) : null, 'lines' => $lines, 'consent' => $consent, 'customer_id' => $customerId,
                'phone' => mb_substr(trim($phone), 0, 20)];

            if ($cart !== null) {
                $cart->fill($data)->save();

                return $cart;
            }

            return Cart::query()->create([...$data, 'company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'phone_key' => $needle,
                'status' => Cart::OPEN, 'token' => Str::random(40)]);
        });
    }

    /** ⓘ অর্ডার বসল — এই ফোনের খোলা কার্ট শেষ; ফেরত: শেষ ধাপে পাঠানো কুপন কোড (থাকলে), অর্ডারে লেখার জন্য */
    public function converted(Storefront $shop, string $phone): ?string
    {
        $open = Cart::query()->where('storefront_id', $shop->id)->where('phone_key', DuplicateGuard::normalisePhone($phone))->where('status', Cart::OPEN);
        $coupon = (clone $open)->whereNotNull('coupon_code')->latest('id')->value('coupon_code');

        $open->update(['status' => Cart::CONVERTED]);

        return $coupon !== null ? (string) $coupon : null;
    }

    public function stop(Cart $cart): void
    {
        Cart::query()->whereKey($cart->id)->whereIn('status', [Cart::OPEN])->update(['status' => Cart::STOPPED]);
    }

    /** ⓘ এই কোম্পানির আজকের মনে করানো; রাতের/সকালের কাজ কোম্পানি ধরে ডাকে; ফেরত: [পাঠানো, থামানো] */
    public function runDue(): array
    {
        $sent = 0;
        $closed = 0;

        // ⓘ মেয়াদ পেরোনো কার্ট বন্ধ
        $closed += Cart::query()->where('status', Cart::OPEN)->where('created_at', '<', now()->subDays(Cart::KEEP_DAYS))->update(['status' => Cart::EXPIRED]);

        // ⓘ দোকানভেদে ধাপ আলাদা (E6) — এখানে মোটা ছাঁকনি, কোনটা আজ ঠিক পাওনা তা [[remindOne()]] দেখে
        // ⛔ Gap 76: only shops that turned reminders on (default off)
        $ids = Cart::query()->where('status', Cart::OPEN)->where('consent', true)
            ->whereHas('storefront', fn ($q) => $q->where('cart_reminders', true))->where('reminders', '<', max(Cart::MAX_REMINDERS, Cart::MAX_STEPS))
            ->where('updated_at', '<=', now()->subHour())
            ->orderBy('updated_at')->orderBy('id')->limit(1000)->pluck('id');

        foreach ($ids as $id) {
            $result = $this->remindOne((int) $id);
            $sent += $result === 'sent' ? 1 : 0;
            $closed += $result === 'closed' ? 1 : 0;
        }

        return [$sent, $closed];
    }

    /** @return 'sent'|'closed'|'skip' */
    public function remindOne(int $id): string
    {
        $mail = null;

        $result = DB::transaction(function () use ($id, &$mail): string {
            $cart = Cart::query()->with('storefront')->lockForUpdate()->find($id);

            if ($cart === null || $cart->status !== Cart::OPEN || ! $cart->consent || $cart->storefront === null || ! $cart->storefront->cart_reminders || ! $this->due($cart)) {
                return 'skip';
            }

            // ⛔ কার্টের পরে এই ফোনে এই দোকানে অর্ডার হয়ে থাকলে — থামে
            $customer = $cart->customer_id !== null ? Customer::query()->find($cart->customer_id) : null;
            // ⓘ অর্ডারে ফোন যেমন লেখা তেমন থাকে — মেলানো একই ছাঁচে ([[DuplicateGuard::normalisePhone()]])
            $ordered = OnlineOrder::query()->where('storefront_id', $cart->storefront_id)->where('created_at', '>=', $cart->created_at)
                ->get(['ship_phone', 'customer_id'])
                ->contains(fn (OnlineOrder $o) => DuplicateGuard::normalisePhone($o->ship_phone) === $cart->phone_key
                    || ($customer !== null && (int) $o->customer_id === (int) $customer->id));

            if ($ordered) {
                $cart->forceFill(['status' => Cart::CONVERTED])->save();

                return 'closed';
            }

            // ⛔ সম্মতির খাতা "না" বললে কিছুই নয়
            if ($customer !== null && $this->consent->allows((int) $customer->id, 'sms') === false) {
                $cart->forceFill(['status' => Cart::STOPPED])->save();

                return 'closed';
            }

            $link = route('commerce.storefront.show', [$cart->storefront->public_id, 'cart' => $cart->token]);
            $coupon = $this->lastStepCoupon($cart);
            $words = ['shop' => $cart->storefront->name(), 'link' => $link, 'code' => $coupon['code'] ?? '', 'offer' => $coupon['name'] ?? ''];
            $this->sms->queue($cart->phone, __($coupon !== null ? 'commerce::cart.sms_coupon' : 'commerce::cart.sms', $words), 'commerce_cart', $cart->id);

            if ($customer !== null && filled($customer->email) && $this->consent->allows((int) $customer->id, 'email') !== false) {
                $mail = [(string) $customer->email, $cart->storefront->name(), $link, $coupon];
            }

            $cart->forceFill(['reminders' => $cart->reminders + 1, 'last_reminded_on' => today(), 'coupon_code' => $coupon['code'] ?? $cart->coupon_code])->save();

            return 'sent';
        });

        if ($mail !== null) {
            try {
                Notification::route('mail', $mail[0])->notify(new CartReminderMail($mail[1], $mail[2], $mail[3]['code'] ?? null, $mail[3]['name'] ?? null));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $result;
    }

    /** ⓘ এই কার্টের পরের ধাপ এখন পাওনা কি না — দোকানের ধাপ থাকলে সেই মতো, নইলে আগের নিয়ম (দিনে একবার, [[Cart::MAX_REMINDERS]] বার) */
    private function due(Cart $cart): bool
    {
        $steps = $cart->storefront->cartSteps();

        if ($steps === []) {
            return $cart->reminders < Cart::MAX_REMINDERS && ! $cart->last_reminded_on?->isSameDay(today());
        }

        // ⓘ প্রতিটা ধাপ আগের ছোঁয়ার (কার্ট রাখা বা আগের বার্তা) এত ঘণ্টা পরে
        return $cart->reminders < count($steps) && $cart->updated_at !== null
            && $cart->updated_at->lte(now()->subHours($steps[$cart->reminders]));
    }

    /**
     * ⛔ শেষ ধাপের কুপন — দোকানে বাছা কোড আজও সই-করা চালু কুপন হলে তবেই; নইলে কুপন ছাড়া (E6)।
     *
     * @return array{code: string, name: string}|null
     */
    private function lastStepCoupon(Cart $cart): ?array
    {
        $steps = $cart->storefront->cartSteps();
        $code = $cart->storefront->cart_coupon;

        if ($steps === [] || $cart->reminders + 1 !== count($steps) || blank($code)) {
            return null;
        }

        return $this->offers->shareableCoupons((string) $code, 1)[0] ?? null;
    }
}
