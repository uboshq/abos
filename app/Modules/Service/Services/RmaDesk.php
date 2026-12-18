<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Modules\Inventory\Models\RmaCase;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Services\RmaService;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ব্র্যান্ড বা সার্ভিস সেন্টারে পাঠানো — জব কার্ড থেকে (সার্ভিস ম্যানেজমেন্ট S4, অংশ ৭)।
 *
 * ⓘ পিস, গুদাম, বদল সব মজুদের [[RmaService]] করে — এখানে নতুন করে লেখা হয় না। জব কার্ড কেবল ধাপ রাখে
 *   ("ব্র্যান্ডে পাঠানো" → ফিরে এলে "প্রস্তুত") আর যা মজুদে নেই: কুরিয়ার, ট্র্যাকিং, কবে ফেরার কথা।
 * ⛔ কেবল নিজের বিক্রির, ওয়ারেন্টির ভেতরের যন্ত্র (খাতায় পিস আছে) — বাইরের যন্ত্রের পিস আমাদের খাতায় নেই।
 */
final class RmaDesk
{
    public function __construct(
        private readonly RmaService $rma,
        private readonly JobWorkflow $workflow,
    ) {}

    /** @param  array{warehouse_id: int, sent_to_kind: string, sent_to_name: string, courier?: ?string, tracking_no?: ?string, expected_back_on?: ?string}  $data */
    public function send(JobCard $job, array $data): JobCard
    {
        return DB::transaction(function () use ($job, $data): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);

            if ($locked->serial_number_id === null || ! $locked->under_warranty || $locked->warranty_void) {
                throw ValidationException::withMessages(['sent_to_name' => __('service::validation.rma_needs_warranty')]);
            }
            if (! in_array($locked->status, [JobCard::RECEIVED, JobCard::DIAGNOSING], true) || $locked->rma_case_id !== null) {
                throw ValidationException::withMessages(['sent_to_name' => __('service::validation.rma_wrong_stage')]);
            }

            $piece = SerialNumber::query()->findOrFail($locked->serial_number_id);
            $case = $this->rma->open($piece->serial_no, [
                'problem' => $locked->problem, 'warehouse_id' => $data['warehouse_id'], 'customer_phone' => $locked->customer_phone,
            ]);
            $case = $this->rma->sendOut($case, $data['sent_to_kind'], $data['sent_to_name']);

            $locked->fill([
                'rma_case_id' => $case->id, 'intake_kind' => JobCard::OWN_RMA,
                'courier' => $data['courier'] ?? null, 'tracking_no' => $data['tracking_no'] ?? null,
                'expected_back_on' => $data['expected_back_on'] ?? null,
                'claim_state' => $locked->claim_state ?? 'open',
                'claim_opened_on' => $locked->claim_opened_on ?? Carbon::today(), // ⭐ ফাঁক ৯৬
            ]);
            $this->workflow->enter($locked, JobCard::SENT_TO_BRAND, __('service::message.rma_sent', ['case' => $case->case_no, 'to' => $case->sent_to_name]));

            return $locked;
        });
    }

    /**
     * ⓘ ফিরে এল — সারানো হয়ে (একই পিস গ্রাহককে) বা বদলে (একই পণ্যের নতুন পিস, ওয়ারেন্টি পুরনোটার বাকি মেয়াদ)।
     *   জব কার্ড "প্রস্তুত" — গ্রাহককে SMS; বিল নেই (ওয়ারেন্টি)।
     */
    public function receive(JobCard $job, ?string $note, ?string $replacement): JobCard
    {
        return DB::transaction(function () use ($job, $note, $replacement): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $case = $locked->rma_case_id === null ? null : RmaCase::query()->find($locked->rma_case_id);
            if ($case === null || $locked->status !== JobCard::SENT_TO_BRAND) {
                throw ValidationException::withMessages(['note' => __('service::validation.rma_not_out')]);
            }

            if ($case->status === RmaCase::SENT_OUT) {
                $case = $this->rma->back($case, $note);
            }
            $case = filled($replacement)
                ? $this->rma->replace($case, trim((string) $replacement))
                : $this->rma->returnToCustomer($case);

            $this->workflow->enter($locked, JobCard::READY, filled($replacement)
                ? __('service::message.rma_replaced', ['case' => $case->case_no, 'no' => trim((string) $replacement)])
                : __('service::message.rma_back', ['case' => $case->case_no]), JobCard::REPAIRED);

            return $locked;
        });
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২০১ — দাবির যে টাকা এল, তার রসিদের **খসড়া** ভাউচার (টাকার হিসাব ডেবিট, অন্যান্য আয় ক্রেডিট), কাজের শাখায়।
     *   ⓘ খাতায় কিছু বসে না — হিসাবরক্ষক ভাউচারের পর্দায় দেখে পাকা করেন (লেখক ≠ পাকাকারী, কোম্পানির নিয়মে)। একটা কাজে একটাই;
     *   আগেরটা বাতিল বা মুছে গেলে আবার বানানো যায়। ⓘ পরে "এল" বাড়লে পুরোনো রসিদ বাতিল করে নতুনটা।
     */
    public function book(JobCard $job, int $moneyAccountId): \App\Modules\Accounts\Models\Voucher
    {
        return DB::transaction(function () use ($job, $moneyAccountId): \App\Modules\Accounts\Models\Voucher {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $received = (string) ($locked->claim_received ?? '0');
            if ($locked->claim_state === 'rejected' || bccomp($received, '0', 4) <= 0) {
                throw ValidationException::withMessages(['money_account_id' => __('service::validation.claim_book_nothing')]);
            }
            $old = $locked->claim_voucher_id === null ? null : \App\Modules\Accounts\Models\Voucher::query()->find($locked->claim_voucher_id);
            if ($old !== null && ! $old->isCancelled()) {
                throw ValidationException::withMessages(['money_account_id' => __('service::validation.claim_book_twice', ['no' => $old->document_no])]);
            }
            $money = \App\Modules\Accounts\Models\Account::query()->whereKey($moneyAccountId)->whereIn('money_kind', \App\Modules\Accounts\Models\Account::MONEY_KINDS)
                ->where('is_group', false)->where('is_active', true)->first();
            if ($money === null) {
                throw ValidationException::withMessages(['money_account_id' => __('service::validation.claim_book_account')]);
            }
            // ⓘ CO-র প্রশ্ন (২০১): দাবি খোলায় ([[claim()]]) বা ব্র্যান্ডে পাঠানোয় (RmaService) খাতায় কোনো পাওনা বসে না — যন্ত্রাংশের খরচ খরচেই যায়, তাই টাকা এলে ক্রেডিট অন্যান্য আয়ে; আয় দুবার গোনা হয় না
            $vouchers = app(\App\Modules\Accounts\Services\VoucherService::class);
            $type = \App\Modules\Accounts\Models\Voucher::RECEIPT;
            $voucher = $vouchers->create([
                'type' => $type,
                'trx_date' => Carbon::today()->toDateString(),
                'branch_id' => $locked->branch_id,
                'narration' => mb_substr((string) __('service::message.claim_book_narration', ['no' => $locked->document_no, 'brand' => (string) $locked->brand]), 0, 250),
            ], $vouchers->twoLineEntry(type: $type, fromAccountId: (int) \App\Modules\Accounts\Services\StandardChart::accountFor(\App\Modules\Accounts\Services\StandardChart::OTHER_INCOME)->id,
                toAccountId: (int) $money->id, amount: $received));
            $locked->forceFill(['claim_voucher_id' => $voucher->id])->save();

            return $voucher;
        });
    }

    /** ⓘ ব্র্যান্ডের কাছে দাবির টাকা আর নিষ্পত্তি — কাজে লেখা আর তালিকা; খাতায় যায় [[book()]]-এর খসড়া রসিদে */
    public function claim(JobCard $job, ?string $amount, string $state, ?string $note, ?string $received = null): JobCard
    {
        // ⭐ ফাঁক ৯৬ — যা এল তা দাবির বেশি নয়; "পাওয়া গেছে" মানে কিছু এসেছে; বাতিলে কিছু আসেনি (abos-64)
        // ⓘ দাবির ঘর ফাঁকা থাকলে কাজে রাখা আগের দাবিই ধরা — মুছে যায় না
        $amount ??= $job->claim_amount === null ? null : (string) $job->claim_amount;
        if ($state === 'rejected') {
            $received = null;
        }
        if ($received !== null && ($amount === null || bccomp($received, $amount, 4) > 0)) {
            throw ValidationException::withMessages(['claim_received' => __('service::validation.claim_received_over')]);
        }
        if ($state === 'settled' && ($received === null || bccomp($received, '0', 4) <= 0)) {
            throw ValidationException::withMessages(['claim_received' => __('service::validation.claim_settled_needs_money')]);
        }
        if (! in_array($state, JobCard::CLAIM_STATES, true)) {
            throw ValidationException::withMessages(['claim_state' => __('service::validation.claim_state')]);
        }
        if (! in_array($job->intake_kind, [JobCard::OWN_REPAIR, JobCard::OWN_RMA], true)) {
            throw ValidationException::withMessages(['claim_state' => __('service::validation.claim_needs_warranty')]);
        }

        $job->fill([
            'claim_amount' => $amount, 'claim_state' => $state, 'claim_note' => $note, 'claim_received' => $received,
            'claim_opened_on' => $job->claim_opened_on ?? Carbon::today(),
            'claim_settled_on' => $state === 'open' ? null : ($job->claim_settled_on ?? Carbon::today()),
        ])->save();

        return $job;
    }
}
