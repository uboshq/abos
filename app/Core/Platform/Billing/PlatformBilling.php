<?php

declare(strict_types=1);

namespace App\Core\Platform\Billing;

use App\Core\Platform\Models\PlatformDiscount;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Platform\Models\PlatformPayment;
use App\Core\Platform\StorageUsage;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ মাস শেষের বিল — প্ল্যাটফর্ম কোম্পানিগুলোকে বিল করে (মালিক, ১৫ ডিসেম্বর ২০২৬ রাত: "মাস শেষে বিলিং এর কাজগুলা … বিলিং গুলা কিভাবে যাবে")।
 *
 * ── হিসাব ─────────────────────────────────────────────────────────────
 * প্ল্যানের দাম (কোম্পানির নিজের দাম থাকলে সেটা; বাৎসরিক চক্রে বছরে একবার, বাৎসরিক দামে)
 * + বাড়তি ব্যবহারকারী × দাম + বাড়তি শাখা × দাম (প্ল্যানে যা ধরা তার বেশি)
 * + বাড়তি স্টোরেজ, প্রতি শুরু হওয়া GB × দাম (প্ল্যানের জায়গার বেশি — প্ল্যাটফর্ম কোম্পানিকে বেশি জায়গা দিলে; [[StorageUsage]], ২০ ডিসেম্বর ২০২৬)
 * − বিশেষ ছাড় (বিলের দিনে চালু থাকা ছাড়গুলোর মধ্যে সবচেয়ে বড়টা — একাধিক ছাড় যোগ হয় না)
 * + VAT (প্ল্যানের হারে, ছাড়ের পরের অঙ্কে) = মোট।
 *
 * ⓘ বিল হয় কেবল চালু (active) কোম্পানির — ট্রায়াল, স্থগিত, বন্ধ, বিক্রেতা নিজে বাদ। একই মাসে দুবার নয় (unique)।
 * ⓘ টাকা সব bcmath, দুই ঘর — float নয়।
 */
final class PlatformBilling
{
    /** ⓘ শেষ তারিখ — বিলের দিন থেকে কত দিন */
    public const DUE_DAYS = 10;

    /**
     * বিলটা কেমন হবে — বানায় না, কেবল হিসাব (পর্দায় "আগে দেখুন"-এর জন্যও)।
     *
     * @return array{lines: list<array{label: string, qty: int, rate: string, amount: string}>, subtotal: string, discount: string, discount_note: ?string, vat: string, total: string, plan_id: ?int}
     */
    public function preview(Company $company, Carbon $day): array
    {
        $plan = $company->platformPlan;
        $yearly = ($company->billing_cycle ?? 'monthly') === 'yearly';

        $base = $company->monthly_price !== null
            ? (string) $company->monthly_price
            : ($yearly && $plan?->yearly_price !== null ? (string) $plan->yearly_price : (string) ($plan?->monthly_price ?? '0'));
        if ($yearly && $company->monthly_price !== null) {
            $base = bcmul($base, '12', 2);
        }

        $lines = [[
            'label' => ($plan?->name() ?? __('platform.bill.no_plan')).' — '.__($yearly ? 'platform.bill.yearly' : 'platform.bill.monthly'),
            'qty' => 1, 'rate' => $base, 'amount' => $base,
        ]];

        $users = DB::table('company_user')->where('company_id', $company->id)->where('is_active', true)->count();
        $branches = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->count();
        $months = $yearly ? 12 : 1;

        $kinds = [
            ['users', $users, (int) ($plan?->max_users ?? 0), (string) ($plan?->extra_user_price ?? '0')],
            ['branches', $branches, (int) ($plan?->max_branches ?? 0), (string) ($plan?->extra_branch_price ?? '0')],
        ];
        // ⭐ বাড়তি কোম্পানি — মূলের বিলে, গ্রাহক নিজে যতগুলো খুলেছেন তার মধ্যে প্যাকেজের বেশি (খালি সীমা = বাড়তি নেই;
        //   CO, মালিকের সিদ্ধান্ত ২০ ডিসেম্বর ২০২৬)। ⓘ সন্তান কোম্পানির আলাদা বিল নেই ([[billable()]])
        if (($company->platform_parent_id ?? null) === null && $plan?->max_companies !== null) {
            $kinds[] = ['companies', app(\App\Core\Platform\PlatformLimits::class)->of($company, 'companies')['used'],
                (int) $plan->max_companies, (string) ($plan->extra_company_price ?? '0')];
        }

        foreach ($kinds as [$kind, $used, $included, $price]) {
            $extra = max(0, $used - $included);
            if ($extra > 0 && bccomp($price, '0', 2) > 0) {
                $rate = bcmul($price, (string) $months, 2);
                $lines[] = ['label' => __('platform.bill.extra_'.$kind, ['n' => $extra]), 'qty' => $extra, 'rate' => $rate, 'amount' => bcmul($rate, (string) $extra, 2)];
            }
        }

        // ⭐ বাড়তি স্টোরেজ — প্ল্যানের জায়গার ওপরে যতগুলো GB শুরু হয়েছে (১ বাইট বেশি = ১ GB), প্রতি GB প্ল্যানের দামে
        $includedBytes = (int) ($plan?->storage_mb ?? 0) * StorageUsage::MB;
        $gbPrice = (string) ($plan?->extra_storage_gb_price ?? '0');
        $overBytes = StorageUsage::used((int) $company->id) - $includedBytes;
        if ($includedBytes > 0 && $overBytes > 0 && bccomp($gbPrice, '0', 2) > 0) {
            $gb = intdiv($overBytes + StorageUsage::GB - 1, StorageUsage::GB);
            $rate = bcmul($gbPrice, (string) $months, 2);
            $lines[] = ['label' => __('platform.bill.extra_storage', ['n' => $gb]), 'qty' => $gb, 'rate' => $rate, 'amount' => bcmul($rate, (string) $gb, 2)];
        }

        $subtotal = '0.00';
        foreach ($lines as $line) {
            $subtotal = bcadd($subtotal, $line['amount'], 2);
        }

        [$discount, $note] = $this->bestDiscount($company, $day, $subtotal);
        $afterDiscount = bcsub($subtotal, $discount, 2);
        $vatPercent = (string) ($plan?->vat_percent ?? '0');
        $vat = $this->round(bcdiv(bcmul($afterDiscount, $vatPercent, 6), '100', 6));

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discount_note' => $note,
            'vat' => $vat,
            'total' => bcadd($afterDiscount, $vat, 2),
            'plan_id' => $plan?->id,
        ];
    }

    /**
     * ⓘ বিলের দিনে চালু ছাড়গুলোর মধ্যে সবচেয়ে বড়টা; বিলের অঙ্ক ছাড়ায় না।
     *
     * @return array{0: string, 1: ?string}
     */
    public function bestDiscount(Company $company, Carbon $day, string $subtotal): array
    {
        $best = '0.00';
        $note = null;

        foreach (PlatformDiscount::query()->where('company_id', $company->id)->whereNull('revoked_at')->get() as $d) {
            if (! $d->activeOn($day)) {
                continue;
            }

            $amount = $d->kind === PlatformDiscount::PERCENT
                ? $this->round(bcdiv(bcmul($subtotal, (string) $d->value, 6), '100', 6))
                : (string) $d->value;
            if (bccomp($amount, $subtotal, 2) > 0) {
                $amount = $subtotal;
            }
            if (bccomp($amount, $best, 2) > 0) {
                $best = $amount;
                $note = ($d->kind === PlatformDiscount::PERCENT ? rtrim(rtrim((string) $d->value, '0'), '.').'%' : '৳'.$d->value).' — '.$d->reason;
            }
        }

        return [$best, $note];
    }

    /** ⓘ এই কোম্পানির এই মাসে বিল হবে কি না */
    public function billable(Company $company, Carbon $day): bool
    {
        if ($company->platform_status !== 'active') {
            return false;
        }
        // ⛔ গ্রাহকের নিজের খোলা কোম্পানির আলাদা বিল নেই — সেটা মূলের প্যাকেজে, মূলের বিলে বাড়তি কোম্পানি হয়ে ওঠে
        //   (CO, মালিকের সিদ্ধান্ত ২০ ডিসেম্বর ২০২৬: "never as a separate ৳0 bill")
        if (($company->platform_parent_id ?? null) !== null) {
            return false;
        }
        if (($company->billing_cycle ?? 'monthly') === 'yearly') {
            // ⓘ বাৎসরিক — বছরে একবার, যে মাসে প্রথম খোলা হয়েছিল
            return (int) ($company->created_at?->month ?? $day->month) === $day->month;
        }

        return true;
    }

    /**
     * ⭐ পরের বিল কবে — "আমার প্যাকেজ"-এর জন্য (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬)।
     * ⓘ বিল বানায় দিনের কাজ (`platform:bills`, প্রতিদিন) — মাসের প্রথম চালেই; তাই এই মাসের বিল হয়ে গেলে পরের মাসের ১ তারিখ,
     *   নাহলে আজই। বাৎসরিক — যে মাসে প্রথম খোলা, বছরে একবার। ট্রায়ালে — ট্রায়াল শেষের পরের দিন; স্থগিত/বন্ধ হলে নেই।
     */
    public function nextBillOn(Company $company, ?Carbon $today = null): ?Carbon
    {
        $today = ($today ?? today())->copy()->startOfDay();

        // ⓘ গ্রাহকের খোলা কোম্পানি — বিল মূলের, তাই পরের বিলও মূলের
        if (($company->platform_parent_id ?? null) !== null) {
            $root = app(\App\Core\Platform\PlatformLimits::class)->root($company);

            return $root->is($company) ? null : $this->nextBillOn($root, $today);
        }

        if ($company->platform_status === 'trial') {
            return $company->trial_ends_at ? Carbon::parse($company->trial_ends_at)->addDay()->startOfDay() : null;
        }
        if ($company->platform_status !== 'active') {
            return null;
        }

        $billed = fn (Carbon $day): bool => PlatformInvoice::query()->where('company_id', $company->id)->where('period', $day->format('Y-m'))->exists();

        if (($company->billing_cycle ?? 'monthly') !== 'yearly') {
            return $billed($today) ? $today->copy()->addMonthNoOverflow()->startOfMonth() : $today;
        }

        $month = (int) ($company->created_at?->month ?? $today->month);
        $candidate = Carbon::create($today->year, $month, 1)->startOfDay();
        if ($candidate->format('Y-m') === $today->format('Y-m')) {
            return $billed($today) ? $candidate->addYear() : $today;
        }

        return $candidate->lessThan($today) ? $candidate->addYear() : $candidate;
    }

    /** ⭐ একটা কোম্পানির এই মাসের বিল — আগে থাকলে সেটাই ফেরত (দুবার নয়) */
    public function issue(Company $company, Carbon $day, ?User $by = null): ?PlatformInvoice
    {
        $period = $day->format('Y-m');
        $existing = PlatformInvoice::query()->where('company_id', $company->id)->where('period', $period)->first();
        if ($existing !== null) {
            return $existing;
        }
        if (! $this->billable($company, $day)) {
            return null;
        }

        $bill = $this->preview($company, $day);
        if (bccomp($bill['total'], '0', 2) <= 0 && bccomp($bill['subtotal'], '0', 2) <= 0) {
            return null;
        }

        return DB::transaction(function () use ($company, $day, $period, $bill, $by): PlatformInvoice {
            $invoice = PlatformInvoice::query()->create([
                'number' => $this->nextNumber($day),
                'company_id' => $company->id,
                'period' => $period,
                'issued_on' => $day->toDateString(),
                'due_on' => $day->copy()->addDays(\App\Core\Platform\Models\PlatformSetting::int('due_days') ?: self::DUE_DAYS)->toDateString(),
                'platform_plan_id' => $bill['plan_id'],
                'lines' => array_merge($bill['lines'], $bill['discount_note'] ? [['label' => __('platform.bill.discount_line', ['note' => $bill['discount_note']]), 'qty' => 1, 'rate' => '-'.$bill['discount'], 'amount' => '-'.$bill['discount']]] : []),
                'subtotal' => $bill['subtotal'],
                'discount' => $bill['discount'],
                'vat' => $bill['vat'],
                'total' => $bill['total'],
                'paid' => '0.00',
                'status' => PlatformInvoice::OPEN,
                'created_by' => $by?->id,
            ]);
            PlatformEvent::write($by, $company->id, 'invoice', $invoice->number, null, $invoice->total, $period);

            return $invoice;
        });
    }

    /**
     * ⭐ সব কোম্পানির এই মাসের বিল — রোজ চলে, মাসের ১ তারিখে (বা না হয়ে থাকলে পরে) বানায়।
     *
     * @return list<PlatformInvoice> কেবল নতুন বানানোগুলো
     */
    public function issueAll(Carbon $day, ?User $by = null): array
    {
        $made = [];
        $period = $day->format('Y-m');
        $done = PlatformInvoice::query()->where('period', $period)->pluck('company_id')->all();

        foreach (Company::query()->where('platform_status', 'active')->whereNotIn('id', $done)->with('platformPlan')->get() as $company) {
            $invoice = $this->issue($company, $day, $by);
            if ($invoice !== null && $invoice->wasRecentlyCreated) {
                $made[] = $invoice;
            }
        }

        return $made;
    }

    /** ⭐ টাকা পাওয়া — বিলের বকেয়ার বেশি নয় */
    public function pay(PlatformInvoice $invoice, string $amount, string $method, ?string $reference, Carbon $on, User $by, string $vds = '0'): PlatformPayment
    {
        // ⭐ উৎসে কাটা মূসক (VDS) — বড় ক্রেতা মূসক কেটে সরকারকে দেয়; টাকা + VDS মিলে বকেয়া শোধ (১৫ ডিসেম্বর ২০২৬)
        $vds = bccomp($vds, '0', 2) > 0 ? $vds : '0';
        if (bccomp($vds, (string) $invoice->vat, 2) > 0) {
            throw ValidationException::withMessages(['vds' => __('platform.bill.vds_too_much', ['vat' => $invoice->vat])]);
        }
        $settles = bcadd($amount, $vds, 2);
        if (in_array($invoice->status, [PlatformInvoice::VOID, PlatformInvoice::PAID], true)) {
            throw ValidationException::withMessages(['amount' => __('platform.bill.not_open')]);
        }
        if (bccomp($amount, '0', 2) < 0 || bccomp($settles, '0', 2) <= 0 || bccomp($settles, $invoice->due(), 2) > 0) {
            throw ValidationException::withMessages(['amount' => __('platform.bill.amount_range', ['due' => $invoice->due()])]);
        }

        return DB::transaction(function () use ($invoice, $amount, $vds, $settles, $method, $reference, $on, $by): PlatformPayment {
            $payment = PlatformPayment::query()->create([
                'receipt_no' => $this->nextReceipt($on), 'vds' => $vds,
                'platform_invoice_id' => $invoice->id, 'amount' => $amount, 'method' => $method,
                'reference' => $reference, 'received_on' => $on->toDateString(), 'recorded_by' => $by->id,
            ]);
            $paid = bcadd((string) $invoice->paid, $settles, 2);
            $invoice->forceFill([
                'paid' => $paid,
                'vds' => bcadd((string) $invoice->vds, $vds, 2),
                'status' => bccomp($paid, (string) $invoice->total, 2) >= 0 ? PlatformInvoice::PAID : PlatformInvoice::PARTLY,
            ])->save();
            PlatformEvent::write($by, $invoice->company_id, 'payment', $invoice->number, $method.($reference ? ' '.$reference : ''), $amount);

            return $payment;
        });
    }

    /** ⭐ বিল বাতিল — কারণসহ; টাকা পাওয়া বিল বাতিল নয় */
    public function void(PlatformInvoice $invoice, string $reason, User $by): void
    {
        if (bccomp((string) $invoice->paid, '0', 2) > 0 || $invoice->status === PlatformInvoice::VOID) {
            throw ValidationException::withMessages(['reason' => __('platform.bill.cannot_void')]);
        }
        $invoice->forceFill(['status' => PlatformInvoice::VOID, 'void_reason' => $reason])->save();
        PlatformEvent::write($by, $invoice->company_id, 'invoice_void', $invoice->number, (string) $invoice->total, null, $reason);
    }

    private function nextReceipt(Carbon $day): string
    {
        $prefix = 'PR-'.$day->format('Ym').'-';
        $last = PlatformPayment::query()->where('receipt_no', 'like', $prefix.'%')->lockForUpdate()->max('receipt_no');
        $n = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    private function nextNumber(Carbon $day): string
    {
        $prefix = 'PB-'.$day->format('Ym').'-';
        $last = PlatformInvoice::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');
        $n = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    private function round(string $value): string
    {
        return bcadd($value, bccomp($value, '0', 6) >= 0 ? '0.005' : '-0.005', 2);
    }
}
