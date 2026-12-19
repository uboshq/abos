<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Contracts\CounterGiftCards;
use App\Core\Services\NoCounterGiftCards;
use App\Core\Contracts\SalesOffers;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Imports\ImportCells;
use App\Modules\Beauty\Models\ReferralReward;
use App\Modules\Beauty\Models\ReferralWelcome;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ রেফারেল (পরিকল্পনার সারি ৪৫; ১৯ ডিসেম্বর ২০২৬) — "কে নিয়ে এলেন" ডেস্কে লেখা, আর নতুন অতিথির প্রথম পাকা বিলে
 *   যিনি নিয়ে এলেন তাঁর নামে স্টোর-ক্রেডিট।
 * ⓘ এক ইঞ্জিন: "কে আনলেন" গ্রাহকের নিজের ঘরে (`customers.referred_by_id` — কাউন্টারের রেফারেল-অফার
 *   [[\App\Modules\Sales\Services\CounterOffers]] আর অনলাইন দোকান [[\App\Modules\Commerce\Services\Referrals]] একই ঘর পড়ে);
 *   ক্রেডিট কাউন্টারের একই কার্ডে ([[CounterGiftCards::cashback()]], খাতায় ৫৩০০ ছাড়ের খরচ / ২১৫১ দায়), বিল বাতিল বা ফেরত হলে
 *   ক্রেডিট নিজে ফেরে ([[\App\Modules\Pos\Services\GiftCardService::clawback()]] — একই বিলের নামে খোলা কার্ড)।
 * ⓘ পুরস্কারের অঙ্ক প্রচারের চালু রেফারেল-অফার থেকে ([[SalesOffers::liveReferralReward()]] — মালিক একবার Promotion-এ রাখেন,
 *   কাউন্টার আর সেলুন একই অঙ্ক); চালু অফার না থাকলে পুরস্কার নেই। পুরনো গ্রাহককে পরে "রেফার্ড" বানানো যায় না — প্রথম পাকা বিলের আগেই
 *   লিখতে হয়, একবার লেখা হলে বদলায় না, নিজেকে বা যাঁকে তিনি নিজে এনেছেন তাঁকে নয়। কাউন্টারের রেফারেল-অফার এই বিলে আগেই
 *   ক্রেডিট দিয়ে থাকলে দ্বিতীয়টা নয়।
 */
final class GuestReferrals
{
    /** "কে নিয়ে এলেন" — ফোন দিয়ে, কোম্পানির ভেতরের গ্রাহক */
    public function setReferrer(Customer $guest, string $phone): Customer
    {
        $fail = fn (string $why) => ValidationException::withMessages(['referrer_phone' => __('beauty::guest.referral.'.$why)]);

        if ($guest->referred_by_id !== null) {
            throw $fail('locked');
        }
        $referrer = ImportCells::customerByPhone($phone);
        if ($referrer === null) {
            throw $fail('not_found');
        }
        if ((int) $referrer->id === (int) $guest->id) {
            throw $fail('self');
        }
        if ((int) $referrer->referred_by_id === (int) $guest->id) {
            throw $fail('loop');
        }
        if ($this->postedBills((int) $guest->id)->exists()) {
            throw $fail('too_late');
        }

        $guest->forceFill(['referred_by_id' => $referrer->id])->save();
        $this->welcome($guest);

        return $referrer;
    }

    /**
     * ⭐ নতুন অতিথির নিজের ছাড় (CO, ১৯ ডিসেম্বর ২০২৬) — প্রচারের চালু রেফারেল-কুপন থেকে তাঁর নামে একবারের কুপন
     *   ([[SalesOffers::issueReferralCoupon()]]); প্রথম বিউটি বিলে নিজে বসে ([[\App\Modules\Beauty\Services\BeautyCheckout::billBooking()]])।
     * ⓘ প্রচার বন্ধ বা এমন অফার নেই = কিছুই নয়; একজনের জন্য একবারই।
     */
    public function welcome(Customer $guest): ?ReferralWelcome
    {
        if ($guest->referred_by_id === null || ReferralWelcome::query()->where('customer_id', $guest->id)->exists()) {
            return null;
        }
        $coupon = app(SalesOffers::class)->issueReferralCoupon((int) $guest->id);

        return $coupon === null ? null : ReferralWelcome::query()->create([
            'customer_id' => $guest->id, 'promotion_id' => $coupon['promotion_id'], 'code' => $coupon['code'],
        ]);
    }

    /** অতিথির এখনো-না-বসা কুপন — কেবল প্রথম পাকা বিলের আগে */
    public function unusedWelcome(int $customerId): ?ReferralWelcome
    {
        if ($this->postedBills($customerId)->exists()) {
            return null;
        }

        return ReferralWelcome::query()->where('customer_id', $customerId)->whereNull('sales_invoice_id')->first();
    }

    /**
     * নিশ্চিত হওয়া বিলটা রেফার হয়ে আসা অতিথির প্রথম বিউটি বিল হলে — যিনি নিয়ে এলেন তাঁর নামে ক্রেডিট, একবারই।
     */
    public function reward(int $invoiceId): ?ReferralReward
    {
        $company = (int) CompanyContext::id();
        $amount = bcadd(app(SalesOffers::class)->liveReferralReward(), '0', 4);
        if (bccomp($amount, '0', 4) <= 0 || app(CounterGiftCards::class) instanceof NoCounterGiftCards) {
            return null;
        }

        $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $company)->with('customer')->find($invoiceId);
        if ($invoice === null || ! in_array($invoice->status, DocumentStatus::POSTED, true) || ! $this->isBeautyBill($company, $invoiceId)) {
            return null;
        }
        $guest = $invoice->customer;
        if ($guest === null || $guest->referred_by_id === null) {
            return null;
        }
        $referrer = Customer::query()->withoutGlobalScopes()->where('company_id', $company)->find((int) $guest->referred_by_id);
        if ($referrer === null || $this->postedBills((int) $guest->id)->whereKeyNot($invoiceId)->exists()) {
            return null;
        }

        // ⓘ কাউন্টারের রেফারেল-অফার এই বিলেই যিনি নিয়ে এলেন তাঁকে কার্ড দিয়ে থাকলে — দ্বিতীয়টা নয়
        if (ReferralReward::query()->where('referred_customer_id', $guest->id)->exists()) {
            return null;
        }
        // ⓘ কাউন্টারের রেফারেল-অফার এই বিলেই যিনি নিয়ে এলেন তাঁকে কার্ড দিয়ে থাকলে — দ্বিতীয় কার্ড নয়, তবে পুরস্কারের সারিটা বসে
        //   (সেই অঙ্কে): নইলে "একবারই"-এর দেয়াল আর অতিথির পাতার "কত পেলেন" সেটা দেখত না (Mac রান bq1: ReferralReward নেই)
        $given = (string) DB::table('pos_gift_card_moves as m')->join('pos_gift_cards as c', 'c.id', '=', 'm.gift_card_id')
            ->where('m.company_id', $company)->where('c.company_id', $company)
            ->where('m.invoice_id', $invoiceId)->where('c.customer_id', $referrer->id)->where('m.kind', 'issue')->sum('m.amount');
        $already = bccomp($given, '0', 4) > 0;

        try {
            return DB::transaction(function () use ($guest, $referrer, $invoice, $amount, $already, $given): ReferralReward {
                $reward = ReferralReward::query()->create([
                    'referred_customer_id' => $guest->id, 'referrer_customer_id' => $referrer->id,
                    'sales_invoice_id' => $invoice->id, 'amount' => $already ? bcadd($given, '0', 4) : $amount,
                ]);
                if (! $already) {
                    // the card takes money as typed at a counter - at most two decimals (GiftCardService::amount(); Mac run bq5:
                    // "300.0000" was refused, so no card and no reward row)
                    app(CounterGiftCards::class)->cashback($referrer, bcadd($amount, '0', 2), $invoice, 'referral');
                }

                return $reward;
            });
        } catch (UniqueConstraintViolationException) {
            return null; // ⓘ একই সাথে দুবার নিশ্চিত — প্রথমটাই থাকে
        }
    }

    /**
     * অতিথির পাতার জন্য — কে নিয়ে এলেন, তিনি নিজে কতজনকে এনেছেন, আর তাতে কত ক্রেডিট পেয়েছেন।
     *
     * @return array{by: ?Customer, brought: int, earned: string, welcome: ?string}
     */
    public function forGuest(Customer $guest): array
    {
        $company = (int) CompanyContext::id();

        return [
            'by' => $guest->referred_by_id !== null
                ? Customer::query()->withoutGlobalScopes()->where('company_id', $company)->find((int) $guest->referred_by_id) : null,
            'brought' => Customer::query()->withoutGlobalScopes()->where('company_id', $company)->where('referred_by_id', $guest->id)->count(),
            'earned' => bcadd((string) ReferralReward::query()->where('referrer_customer_id', $guest->id)->sum('amount'), '0', 4),
            'welcome' => $this->unusedWelcome((int) $guest->id)?->code,
        ];
    }

    private function postedBills(int $customerId): \Illuminate\Database\Eloquent\Builder
    {
        return SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->where('customer_id', $customerId)->whereIn('status', DocumentStatus::POSTED);
    }

    /** বিউটির বিল — বুকিং, দলের বুকিংয়ের লাইন, ওয়াক-ইন টোকেন বা কর্মীসহ লাইন ([[\App\Modules\Beauty\Reports\BeautyReports]]-এর একই চার পথ) */
    private function isBeautyBill(int $company, int $invoiceId): bool
    {
        foreach (['bw_appointments', 'bw_appointment_lines', 'bw_queue_tickets', 'bw_bill_lines'] as $table) {
            if (DB::table($table)->where('company_id', $company)->where('sales_invoice_id', $invoiceId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
