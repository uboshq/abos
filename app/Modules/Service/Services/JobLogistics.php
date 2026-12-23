<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\Actor;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\LoanerIssue;
use App\Modules\Service\Models\Trip;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ S6 ধাপ ১ — লোনার যন্ত্র আর আনা-নেওয়া (পরিকল্পনার অংশ ১৪; RepairDesk/ServiceM8-এর loaner আর pickup/drop-off)।
 *
 * ⓘ লোনার: একটা জবে একসাথে একটাই; দেওয়ার সময় যন্ত্রটা "বাইরে", ফেরালে "আছে" (নষ্ট হলে "বাতিল")।
 * ⛔ লোনার ফেরত না এলে মেরামত করা যন্ত্র হাতে দেওয়া যায় না ([[JobBilling::deliver()]])।
 * ⭐ ফাঁক ৪৯ — জামানত খাতায়: নেওয়ায় ২১৫৬ দায় (আয় নয়), ভালো ফেরতে টাকা ফেরত, নষ্ট হলে রাখা → ৪৩০০।
 * ⓘ যাত্রা: পরিকল্পনা → হয়েছে/হয়নি/বাতিল; খরচ থাকলে টাকার কাজের বিলে সেবা পণ্য হয়ে ওঠে ([[JobBilling::linesFor()]])।
 */
final class JobLogistics
{
    /**
     * ⓘ জবের শাখার টিল আর শাখাহীন খাত — অন্য শাখার টিল বাদ (abos-64)। খাতের নিজের শাখা নেই; টিল ([[CashTill]]) শাখা বলে।
     *   Mac sv21: আগের `accounts.branch_id` ঘরটাই ছিল না → কাজের পাতা ৫০০।
     */
    public static function tillWall(int $branchId): \Closure
    {
        return fn ($q) => $q->whereNotIn('accounts.id', \App\Modules\Accounts\Models\CashTill::query()->withoutGlobalScope('viewed-branch')
            ->whereNotNull('account_id')->whereNotNull('branch_id')->where('branch_id', '!=', $branchId)->select('account_id'));
    }

    /** @param  int|null  $moneyAccountId  ⭐ ফাঁক ৪৯ — জামানত কোন টাকার খাতে এল (নগদ/ব্যাংক/MFS); জামানত থাকলে বাধ্যতামূলক */
    public function lend(JobCard $job, Loaner $loaner, ?string $deposit, ?int $moneyAccountId = null): LoanerIssue
    {
        return DB::transaction(function () use ($job, $loaner, $deposit, $moneyAccountId): LoanerIssue {
            /** @var Loaner $locked */
            $locked = Loaner::acrossBranches()->lockForUpdate()->findOrFail($loaner->id);
            if ($locked->status !== Loaner::AVAILABLE) {
                throw ValidationException::withMessages(['loaner_id' => __('service::validation.loaner_not_available')]);
            }
            if ($job->openLoaner() !== null) {
                throw ValidationException::withMessages(['loaner_id' => __('service::validation.loaner_already_out')]);
            }
            if (! $job->isOpen()) {
                throw ValidationException::withMessages(['loaner_id' => __('service::validation.job_closed')]);
            }

            $amount = bcadd($deposit ?? (string) $locked->deposit_amount, '0', 4);
            // ⓘ খাত সক্রিয় টাকার খাত হতে হবে — পর্দা ছাড়া অন্য পথেও (Service Mgt)
            if ($moneyAccountId !== null && ! \App\Modules\Accounts\Models\Account::query()->whereKey($moneyAccountId)
                ->whereIn('money_kind', \App\Modules\Accounts\Models\Account::MONEY_KINDS)->where('is_group', false)->where('is_active', true)
                ->where(\App\Modules\Service\Services\JobLogistics::tillWall((int) $job->branch_id))->exists()) {
                throw ValidationException::withMessages(['money_account_id' => __('service::validation.deposit_account_needed')]);
            }
            if (bccomp($amount, '0', 4) > 0 && $moneyAccountId === null) {
                throw ValidationException::withMessages(['money_account_id' => __('service::validation.deposit_account_needed')]);
            }

            $locked->forceFill(['status' => Loaner::OUT])->save();

            $issue = LoanerIssue::query()->create([
                'loaner_id' => $locked->id, 'job_card_id' => $job->id, 'issued_at' => Carbon::now(),
                'deposit_amount' => $amount, 'issued_by' => Actor::userId(),
                'money_account_id' => bccomp($amount, '0', 4) > 0 ? $moneyAccountId : null,
            ]);

            // ⭐ ফাঁক ৪৯ — জামানত হাতে এল: ডেবিট টাকার খাত / ক্রেডিট ২১৫৬ গ্রাহকের জামানত
            if (bccomp($amount, '0', 4) > 0) {
                $voucher = $this->voucher(Voucher::RECEIPT, $job, (int) StandardChart::accountFor(StandardChart::CUSTOMER_DEPOSITS)->id, (int) $moneyAccountId, $amount,
                    __('service::field.deposit_taken_narration', ['no' => $job->document_no, 'loaner' => $locked->name]));
                $issue->forceFill(['deposit_voucher_id' => $voucher->id])->save();
            }

            return $issue;
        });
    }

    /** ⓘ কাউন্টারের টাকার কাগজ — জবের শাখায়, আজকের তারিখে, সাথে সাথে খাতায় (গিফট কার্ডের মতো [[GiftCardService::sell()]]) */
    private function voucher(string $type, JobCard $job, int $fromAccountId, int $toAccountId, string $amount, string $narration): Voucher
    {
        $vouchers = app(VoucherService::class);

        return $vouchers->post($vouchers->create([
            'type' => $type,
            'trx_date' => Carbon::now()->toDateString(),
            'branch_id' => $job->branch_id,
            'narration' => $narration,
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $vouchers->twoLineEntry(type: $type, fromAccountId: $fromAccountId, toAccountId: $toAccountId, amount: $amount)));
    }

    /** @param  string|null  $kept  ⭐ নষ্ট হলে জামানতের কতটা রাখা (null = পুরোটা); বাকিটা ফেরত */
    public function takeBack(JobCard $job, bool $damaged, ?string $note, ?string $kept = null): LoanerIssue
    {
        return DB::transaction(function () use ($job, $damaged, $note, $kept): LoanerIssue {
            $issue = LoanerIssue::query()->where('job_card_id', $job->id)->whereNull('returned_at')->lockForUpdate()->first();
            if ($issue === null) {
                throw ValidationException::withMessages(['loaner' => __('service::validation.no_loaner_out')]);
            }
            if ($damaged && trim((string) $note) === '') {
                throw ValidationException::withMessages(['return_note' => __('service::validation.reason_needed')]);
            }

            $issue->forceFill(['returned_at' => Carbon::now(), 'damaged' => $damaged, 'return_note' => $note, 'received_by' => Actor::userId()])->save();
            Loaner::acrossBranches()->whereKey($issue->loaner_id)->update(['status' => $damaged ? Loaner::RETIRED : Loaner::AVAILABLE]);

            // ⭐ ফাঁক ৪৯ — জামানতের নিষ্পত্তি: ভালো ফেরতে যে খাতে এসেছিল সেখান থেকে ফেরত; নষ্ট হলে রাখা (অন্যান্য আয়, কারণ লেখা বাধ্যতামূলক)
            if ($issue->deposit_voucher_id !== null && $issue->settle_voucher_id === null) {
                $deposits = (int) StandardChart::accountFor(StandardChart::CUSTOMER_DEPOSITS)->id;
                $amount = bcadd((string) $issue->deposit_amount, '0', 4);
                // ⓘ নষ্ট হলে কতটা রাখা — না বললে পুরোটা; জামানতের বেশি নয়; বাকিটা ফেরত (RepairDesk-এর "deduct")
                $keep = $damaged ? ($kept === null ? $amount : bcadd($kept, '0', 4)) : '0.0000';
                if (bccomp($keep, $amount, 4) > 0) {
                    throw ValidationException::withMessages(['kept_amount' => __('service::validation.kept_over_deposit')]);
                }
                $refund = bcsub($amount, $keep, 4);
                $last = null;
                if (bccomp($keep, '0', 4) > 0) {
                    $last = $this->voucher(Voucher::JOURNAL, $job, (int) StandardChart::accountFor(StandardChart::OTHER_INCOME)->id, $deposits, $keep,
                        __('service::field.deposit_kept_narration', ['no' => $job->document_no, 'note' => (string) $note]));
                }
                if (bccomp($refund, '0', 4) > 0) {
                    $last = $this->voucher(Voucher::PAYMENT, $job, (int) $issue->money_account_id, $deposits, $refund,
                        __('service::field.deposit_refund_narration', ['no' => $job->document_no]));
                }
                $issue->forceFill(['settle_voucher_id' => $last?->id])->save();
            }

            return $issue;
        });
    }

    /** @param  array{kind: string, address: string, contact_phone?: ?string, scheduled_on: string, slot?: ?string, rider?: ?string, fee?: ?string, note?: ?string}  $data */
    public function plan(JobCard $job, array $data): Trip
    {
        if ($data['kind'] === Trip::DROP && ! in_array($job->status, [JobCard::READY], true)) {
            throw ValidationException::withMessages(['kind' => __('service::validation.drop_when_ready')]);
        }
        if ($data['kind'] === Trip::PICKUP && $job->status !== JobCard::RECEIVED) {
            throw ValidationException::withMessages(['kind' => __('service::validation.pickup_when_received')]);
        }

        return Trip::query()->create([...$data, 'job_card_id' => $job->id, 'state' => Trip::PLANNED,
            'fee' => $data['fee'] ?? '0', 'created_by' => Actor::userId()]);
    }

    public function settle(Trip $trip, string $state, ?string $note): Trip
    {
        if ($trip->state !== Trip::PLANNED || ! in_array($state, [Trip::DONE, Trip::FAILED, Trip::CANCELLED], true)) {
            throw ValidationException::withMessages(['state' => __('service::validation.trip_settled')]);
        }
        if ($state !== Trip::DONE && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => __('service::validation.reason_needed')]);
        }
        // ⛔ বিল হয়ে যাওয়া কাজের যাত্রা বাতিল করলে বিলে ভুল অঙ্ক থাকত — তখন আগে বিল বাতিল
        if ($state === Trip::CANCELLED && $trip->job?->sales_invoice_id !== null && $trip->job->invoice?->status !== \App\Core\Support\DocumentStatus::CANCELLED) {
            throw ValidationException::withMessages(['state' => __('service::validation.trip_on_bill')]);
        }

        $trip->forceFill(['state' => $state, 'note' => $note ?? $trip->note, 'done_at' => Carbon::now(), 'done_by' => Actor::userId()])->save();

        return $trip;
    }
}
