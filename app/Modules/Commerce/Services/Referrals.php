<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\OnlineGiftCards;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Referral;
use App\Modules\Commerce\Models\ReferralCode;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * ⭐ D5ছ (25 Dec 2026) — রেফারাল / অ্যাফিলিয়েট।
 *
 * ── ⛔ এক ইঞ্জিন ────────────────────────────────────────────────
 * - "কে আনলেন" গ্রাহকের নিজের ঘরে — `customers.referred_by_id` (কাউন্টারের রেফারেল-অফারও এটাই পড়ে, [[CounterOffers]])।
 * - পুরস্কার কাউন্টারের একই পথে: যিনি আনলেন তাঁর নামে স্টোর ক্রেডিট ([[OnlineGiftCards::cashback()]], 'referral') —
 *   খাতায় ডেবিট ছাড়ের খরচ / ক্রেডিট ২১৫১ দায়, বিলে বাঁধা।
 *
 * ── ⛔ জালিয়াতির পাহারা ────────────────────────────────────────
 * - নিজেকে নিজে নয়; যিনি আনলেন তিনি চালু গ্রাহক আর একই শাখার।
 * - কেবল একেবারে নতুন ক্রেতা: আগে কোনো "কে আনলেন" নেই, আগে কোনো বিক্রয় আদেশ বা বিল নেই। এক ক্রেতায় একবারই (ইউনিক)।
 * - পুরস্কার কেবল প্রথম অর্ডার হাতে পৌঁছে ফেরতের দিন পেরোলে, কোনো ফেরতের অনুরোধ না থাকলে, বিল পোস্ট হলে; বাতিল হলে বাদ।
 * - সর্বনিম্ন অর্ডার দোকানের সেটিংয়ে; অঙ্ক = নির্দিষ্ট টাকা + পণ্যের দামের শতকরা (ভ্যাট আর ডেলিভারি ছাড়া)।
 */
final class Referrals
{
    public const SESSION = 'commerce_ref.';

    public function __construct(private readonly OnlineReturns $returns) {}

    public function codeFor(Customer $customer): string
    {
        $row = ReferralCode::query()->where('customer_id', $customer->id)->first();

        if ($row !== null) {
            return $row->code;
        }

        do {
            $code = Str::upper(Str::random(8));
        } while (ReferralCode::query()->withoutGlobalScopes()->where('code', $code)->exists() || preg_match('/^[A-Z0-9]{8}$/', $code) !== 1);

        return ReferralCode::query()->create(['company_id' => CompanyContext::id(), 'customer_id' => $customer->id, 'code' => $code])->code;
    }

    /** ⓘ দোকানের পাতা ?ref=… নিয়ে খুললে সেশনে মনে রাখা — অচেনা কোড চুপচাপ বাদ */
    public function remember(Request $request, Storefront $shop): void
    {
        $code = Str::upper(trim(PhoneInput::text($request, 'ref', '')));

        if (! (bool) $shop->referral_on || preg_match('/^[A-Z0-9]{8}$/', $code) !== 1 || ! $request->hasSession()) {
            return;
        }

        $owner = ReferralCode::query()->where('code', $code)->value('customer_id');

        if ($owner !== null) {
            $request->session()->put(self::SESSION.$shop->id, (int) $owner);
        }
    }

    public function rememberedFor(Request $request, Storefront $shop): ?int
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION.$shop->id) : null;

        return is_int($id) ? $id : null;
    }

    /** ⭐ চেকআউটের লেনদেনের ভেতরে — নতুন ক্রেতার প্রথম অর্ডারে "কে আনলেন" বসানো; না মিললে কিছুই না (অর্ডার থামে না) */
    public function attach(Storefront $shop, Customer $buyer, OnlineOrder $order, ?int $referrerId): void
    {
        if (! (bool) $shop->referral_on || $referrerId === null || $referrerId === (int) $buyer->id || $buyer->referred_by_id !== null) {
            return;
        }

        $referrer = Customer::query()->find($referrerId);

        if ($referrer === null || ! (bool) $referrer->is_active || (int) $referrer->branch_id !== (int) $shop->branch_id) {
            return;
        }

        // ⛔ একেবারে নতুন: এই অর্ডারের বিক্রয় আদেশ ছাড়া আর কিছু নেই, কোনো বিল নেই
        $otherOrders = SalesOrder::query()->where('customer_id', $buyer->id)->whereKeyNot($order->sales_order_id)->exists();
        $anyBill = SalesInvoice::query()->where('customer_id', $buyer->id)->exists();

        if ($otherOrders || $anyBill || Referral::query()->where('customer_id', $buyer->id)->exists()) {
            return;
        }

        Customer::query()->whereKey($buyer->id)->update(['referred_by_id' => $referrer->id]);

        Referral::query()->create([
            'company_id' => CompanyContext::id(),
            'storefront_id' => $shop->id,
            'referrer_id' => $referrer->id,
            'customer_id' => $buyer->id,
            'online_order_id' => $order->id,
            'status' => Referral::PENDING,
        ]);
    }

    /** ⓘ এই কোম্পানির অপেক্ষার রেফারাল — রাতের কাজ ডাকে; ফেরত: [পুরস্কার, বাদ] */
    public function settleDue(): array
    {
        $rewarded = 0;
        $voided = 0;

        foreach (Referral::query()->where('status', Referral::PENDING)->orderBy('id')->limit(500)->pluck('id') as $id) {
            $result = $this->settle((int) $id);
            $rewarded += $result === Referral::REWARDED ? 1 : 0;
            $voided += $result === Referral::VOID ? 1 : 0;
        }

        return [$rewarded, $voided];
    }

    /** @return string|null নতুন অবস্থা, বা null — এখনো অপেক্ষা */
    public function settle(int $id): ?string
    {
        return DB::transaction(function () use ($id): ?string {
            $row = Referral::query()->lockForUpdate()->find($id);

            if ($row === null || $row->status !== Referral::PENDING) {
                return null;
            }

            $order = OnlineOrder::query()->find($row->online_order_id);
            $shop = Storefront::acrossBranches()->find($row->storefront_id);

            if ($order === null || $shop === null || $order->status === OnlineOrderStatus::CANCELLED) {
                return $this->void($row, 'cancelled');
            }

            // ⓘ পৌঁছায়নি, বা ফেরতের দিন চলছে — অপেক্ষা
            $shipment = Shipment::query()->where('online_order_id', $order->id)->latest('id')->first();

            if ($order->status !== OnlineOrderStatus::HANDED_OVER || ($shipment !== null && ! $shipment->status->reachedBuyer()) || $this->returns->returnable($order)) {
                return null;
            }

            if (OnlineReturn::query()->where('online_order_id', $order->id)->where('status', '!=', OnlineReturn::REJECTED)->exists()) {
                return $this->void($row, 'returned');
            }

            $bill = $this->returns->billsOf($order)->first();

            if ($bill === null) {
                return null;
            }

            $goods = (string) (SalesOrder::query()->whereKey($order->sales_order_id)->value('subtotal') ?? '0');

            if (bccomp($goods, (string) $shop->referral_min_order, 4) < 0) {
                return $this->void($row, 'below_min');
            }

            $amount = bcadd((string) $shop->referral_reward, bcdiv(bcmul($goods, (string) $shop->referral_percent, 4), '100', 4), 2);
            $referrer = Customer::query()->find($row->referrer_id);

            if (bccomp($amount, '0', 2) <= 0 || $referrer === null || ! (bool) $referrer->is_active) {
                return $this->void($row, 'nothing');
            }

            // ⓘ স্টোর ক্রেডিট খুচরা বিক্রি আর হিসাব চালু থাকলেই — নইলে অপেক্ষা ([[OrderGiftCards::isOn()]])
            if (! app(OrderGiftCards::class)->isOn()) {
                return null;
            }

            try {
                $cardId = app(OnlineGiftCards::class)->cashback($referrer, $amount, SalesInvoice::query()->findOrFail($bill->id), 'referral');
            } catch (Throwable $e) {
                report($e);

                return null;
            }

            $row->fill(['status' => Referral::REWARDED, 'amount' => $amount, 'gift_card_id' => $cardId, 'invoice_id' => $bill->id, 'decided_at' => now()])->save();

            return Referral::REWARDED;
        });
    }

    private function void(Referral $row, string $reason): string
    {
        $row->fill(['status' => Referral::VOID, 'reason' => $reason, 'decided_at' => now()])->save();

        return Referral::VOID;
    }
}
