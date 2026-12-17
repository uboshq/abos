<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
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
 *
 * ── ⛔ কতবার ───────────────────────────────────────────────────
 * - দিনে একবার (`last_reminded_on`), সব মিলিয়ে [[Cart::MAX_REMINDERS]] বার, কার্ট [[Cart::KEEP_DAYS]] দিন পর্যন্ত।
 * - সেই ফোনে এই দোকানে কার্টের পরে অর্ডার হলে থামে (converted) — পাঠানোর ঠিক আগে আবার দেখা হয়।
 *
 * ⓘ পাঠানো কোম্পানির নিজের SMS সারিতে ([[SmsOutboxService]]); গ্রাহকের মেইল থাকলে মেইলও (সারিতে, ShouldQueue)।
 */
final class CartReminders
{
    public function __construct(
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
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

    /** ⓘ অর্ডার বসল — এই ফোনের খোলা কার্ট শেষ */
    public function converted(Storefront $shop, string $phone): void
    {
        Cart::query()->where('storefront_id', $shop->id)->where('phone_key', DuplicateGuard::normalisePhone($phone))->where('status', Cart::OPEN)
            ->update(['status' => Cart::CONVERTED]);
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

        $ids = Cart::query()->where('status', Cart::OPEN)->where('consent', true)->where('reminders', '<', Cart::MAX_REMINDERS)
            ->where('updated_at', '<=', now()->subHour())
            ->where(fn ($q) => $q->whereNull('last_reminded_on')->orWhereDate('last_reminded_on', '<', today()))
            ->orderBy('id')->limit(1000)->pluck('id');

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

            if ($cart === null || $cart->status !== Cart::OPEN || ! $cart->consent || $cart->reminders >= Cart::MAX_REMINDERS
                || $cart->last_reminded_on?->isSameDay(today()) || $cart->storefront === null) {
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
            $this->sms->queue($cart->phone, __('commerce::cart.sms', ['shop' => $cart->storefront->name(), 'link' => $link]), 'commerce_cart', $cart->id);

            if ($customer !== null && filled($customer->email) && $this->consent->allows((int) $customer->id, 'email') !== false) {
                $mail = [(string) $customer->email, $cart->storefront->name(), $link];
            }

            $cart->forceFill(['reminders' => $cart->reminders + 1, 'last_reminded_on' => today()])->save();

            return 'sent';
        });

        if ($mail !== null) {
            try {
                Notification::route('mail', $mail[0])->notify(new CartReminderMail($mail[1], $mail[2]));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $result;
    }
}
