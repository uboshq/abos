<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\Money;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Sales\Models\CounterEmi;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Support\EmiCharge;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কাউন্টারে কার্ডে কিস্তি (EMI) — সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬ (গ্যাজেট কাউন্টার; পর্দার টাইল এখনো "শীঘ্রই")।
 *
 * ── ⓘ খাতায় কী বসে ─────────────────────────────────────────────────
 *   ১. রসিদ — আগের মতোই, পুরো অঙ্কে: Dr ব্যাংক / Cr পাওনা। বিলের বাকি ০ (গ্রাহক পুরোটা দিয়েছেন; কিস্তি ব্যাংকের সাথে)।
 *   ২. চার্জ — আলাদা খরচের ভাউচার, একই লেনদেনে: Dr ব্যাংকের চার্জ (৫২১০) / Cr সেই ব্যাংক।
 *   ⇒ ব্যাংকের খাতে ঠিক অঙ্ক − চার্জ — ব্যাংকের বিবরণী যা দেখায়।
 * ⓘ খরচের ভাউচার, জাবেদা নয়: জাবেদায় টাকার খাত চলে না ([[VoucherService]]-এর `journal` ছাঁচ)।
 * ⓘ চার্জ রসিদের সাথেই পাকা বা খসড়া — আলাদা পথ নয় ([[record()]])।
 *
 * ── ⛔ কখন থামে (কিছুই লেখা হয় না — যাচাই বিলের আগেই, [[PosService::split()]] থেকে) ──
 * প্ল্যান নেই/বন্ধ · পদ্ধতি নগদ/বিকাশ/চেক বা খাত ব্যাংকের নয় · প্ল্যানের পদ্ধতির ব্যাংক-খাত আর বাছা পদ্ধতির খাত আলাদা ·
 * ভাগটা প্ল্যানের ন্যূনতমের নিচে।
 */
final class CounterEmiService
{
    public function __construct(private readonly VoucherService $vouchers) {}

    /**
     * ভাগের প্ল্যান যাচাই — খাতায় লেখার আগে।
     *
     * ⓘ "একই ব্যাংক" = একই ব্যাংক-খাত: টাকা যে খাতে নামে, চার্জও সেই খাত থেকে কাটে। একই ব্যাংকের দুইটা কার্ড মেশিন (দুইটা পদ্ধতি,
     *   এক খাত) একই প্ল্যান মানে।
     */
    public function planFor(?PaymentMethod $method, mixed $planId, string $amount, string $field = 'payments'): ?EmiPlan
    {
        if (blank($planId)) {
            return null;
        }

        $plan = EmiPlan::query()->active()->with('paymentMethod.account')->find((int) $planId);

        if ($plan === null) {
            throw ValidationException::withMessages([$field => __('sales::validation.emi_plan_unknown')]);
        }

        if ($method === null || ! EmiPlanService::takesEmi($method)) {
            throw ValidationException::withMessages([$field => __('sales::validation.emi_needs_card', [
                'method' => $method?->name() ?? __('sales::validation.emi_cash'),
            ])]);
        }

        if ($plan->paymentMethod === null || (int) $plan->paymentMethod->account_id !== (int) $method->account_id) {
            throw ValidationException::withMessages([$field => __('sales::validation.emi_other_bank', [
                'plan' => $plan->label(),
                'method' => $method->name(),
            ])]);
        }

        if ($plan->min_amount !== null && bccomp(Money::of($amount), (string) $plan->min_amount, 4) < 0) {
            throw ValidationException::withMessages([$field => __('sales::validation.emi_below_minimum', [
                'plan' => $plan->label(),
                'min' => Money::format((string) $plan->min_amount),
                'amount' => Money::format($amount),
            ])]);
        }

        return $plan;
    }

    /** ⓘ রসিদের বিবরণে যোগ হয় — "EMI: City Bank কার্ড · ১২ মাস" */
    public function narrationOf(EmiPlan $plan): string
    {
        return __('sales::message.pos_emi_narration', ['plan' => $plan->label()]);
    }

    /**
     * রসিদ পাকা হওয়ার পরে — চার্জের খরচ ভাউচার আর বিলের EMI-দাগ। ডাকনেওয়ালার লেনদেনের ভেতরে।
     */
    public function record(SalesInvoice $invoice, Voucher $receipt, EmiPlan $plan, PaymentMethod $method, int $bankAccountId, string $amount, string $trxDate): CounterEmi
    {
        $rate = (string) $plan->merchant_rate;
        $charge = EmiCharge::charge($amount, $rate);
        $chargeVoucher = null;

        if (bccomp($charge, '0', 4) > 0) {
            // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা ([[StandardChart::accountFor()]])
            $expense = StandardChart::accountFor(StandardChart::BANK_CHARGES);
            $narration = __('sales::message.pos_emi_charge_narration', [
                'no' => $invoice->document_no,
                'plan' => $plan->label(),
                'rate' => rtrim(rtrim(Money::of($rate), '0'), '.'),
            ]);

            $draft = $this->vouchers->create(
                [
                    'type' => Voucher::EXPENSE,
                    'trx_date' => $trxDate,
                    'branch_id' => $invoice->branch_id,
                    'instrument' => 'transfer',
                    'instrument_no' => $receipt->instrument_no,
                    'narration' => $narration,
                    'expense_account_id' => $expense->id,
                    'payee_name' => Account::query()->find($bankAccountId)?->label(),
                    'against_type' => SalesInvoice::drillSourceType(),
                    'against_id' => $invoice->id,
                    'origin' => Voucher::ORIGIN_COUNTER,
                ],
                $this->vouchers->twoLineEntry(Voucher::EXPENSE, $bankAccountId, (int) $expense->id, $charge, $narration),
            );

            /*
             * ⛔ চার্জ রসিদের সাথেই চলে — নিজের আলাদা "সবসময় পাকা" পথ নয় (সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬; মালিকের নিয়ম auto-approval
             *   বাদ, ২৬ সেপ্টেম্বর)। রসিদ পাকা হলে চার্জও এখনই; রসিদ খসড়া থাকলে চার্জও খসড়া, রসিদের সাথে বাঁধা (CounterEmi-তে)।
             * ⚠️ খোলা প্রশ্ন: কাউন্টারের রসিদ আজ `counter_deposit`-এর ছক দেখে না ([[PosService::takeMoney()]]) — সিদ্ধান্ত সমন্বয়কারী/মালিকের।
             */
            $chargeVoucher = $receipt->isPosted() ? $this->vouchers->post($draft) : $draft;
        }

        return CounterEmi::query()->create([
            'company_id' => $invoice->company_id,
            'sales_invoice_id' => $invoice->id,
            'emi_plan_id' => $plan->id,
            'payment_method_id' => $method->id,
            'months' => $plan->months,
            'merchant_rate' => $rate,
            'amount' => Money::of($amount),
            'charge' => $charge,
            'receipt_voucher_id' => $receipt->id,
            'charge_voucher_id' => $chargeVoucher?->id,
        ]);
    }
}
