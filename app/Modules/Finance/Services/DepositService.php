<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Finance\Listeners\UndoThePaperOfACancelledVoucher;
use App\Modules\Finance\Models\Deposit;
use App\Modules\Finance\Models\DepositAccrual;
use App\Modules\Finance\Models\DepositKind;
use App\Modules\Finance\Models\DepositMovement;
use App\Modules\Finance\Models\Institution;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * জমা — টাকা সরিয়ে রাখা, আর তার হিসাব।
 *
 * ── কোন দাখিলা কখন, এক নজরে ──────────────────────────────────────────
 * চারটা ঘটনা, আর "কার নামে" ঘরটা প্রতিটার অর্ধেক ঠিক করে:
 *
 *   খোলা / কিস্তি   ব্যবসার নামে → Dr ১১৬০ জমা      · Cr নগদ/ব্যাংক
 *                   মালিকের নামে → Dr ৩২০০ উত্তোলন · Cr নগদ/ব্যাংক
 *
 *   মুনাফা তোলা     ব্যবসার নামে → Dr নগদ/ব্যাংক · Cr ৪৩১০ মুনাফা আয়
 *                   মালিকের নামে → Dr নগদ/ব্যাংক · Cr ৩২০০ উত্তোলন
 *
 *   ভাঙা / মেয়াদ    ব্যবসার নামে → Dr নগদ · Cr ১১৬০ মূলধন · Cr ৪৩১০ বাড়তি
 *                   মালিকের নামে → Dr নগদ · Cr ৩২০০ পুরোটা
 *
 * ── মালিকের কাগজের মুনাফা কেন উত্তোলন কমায় ───────────────────────────
 * সঞ্চয়পত্রটা মালিকের, তাই মুনাফাটাও মালিকের। সেটা ব্যবসার হিসাবে
 * জমা পড়া মানে মালিক নিজের টাকা ব্যবসায় ঢোকাচ্ছেন — অর্থাৎ তাঁর
 * উত্তোলন কমছে।
 *
 * আয় হিসেবে লিখলে ব্যবসার মুনাফা ফুলে যেত এমন টাকায় যা ব্যবসা কখনো
 * উপার্জন করেনি — আর ওই মুনাফার উপর কর বসত।
 */
final class DepositService
{
    use ReadsTheRowUnderLock;

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly VoucherService $vouchers,
        private readonly InstitutionService $institutions,

        // ⛔ সই ছাড়া জমায় টাকা নড়ে না — অডিট গ১, ৪ অক্টোবর ২০২৬ ([[FinanceSignature]])
        private readonly FinanceSignature $signature,
    ) {}

    /**
     * টাকা রাখা হলো।
     *
     * ── কেন এখানে খসড়া নেই, মূলধনে ছিল ──────────────────────────────
     * মূলধনে কথা আর টাকা প্রায়ই আলাদা দিনে — "মালিক পাঁচ লাখ দেবেন"।
     * জমায় ওটা নেই: ব্যাংকের রসিদ হাতে না এলে কেউ FD খুলেছে বলে না।
     * খসড়া রাখলে সেটা এমন একটা ধাপ হত যা সবাই এড়িয়ে যেত।
     *
     * @param  array<string, mixed>  $data
     */
    public function open(array $data): Deposit
    {
        return DB::transaction(function () use ($data) {
            $kind = DepositKind::query()->findOrFail($data['kind_id']);
            $from = $this->money($data['funded_from_account_id'], 'funded_from_account_id');

            $this->assertSane($kind, $data);

            // ⭐ কোথায় রাখা — তালিকা থেকে; পুরনো লেখা ঘরটাও ভরে থাকে
            $institutionId = $this->institutions->resolve($data, Institution::BANK);

            // ⛔ যে বাক্স থেকে টাকা গেল তার শাখায় — উপরের শাখায় নয়; নম্বরও সেই শাখার সিরিজে (ec, ১৯ অক্টোবর ২০২৬; [[FinanceSignature::branchFor()]])
            $branchId = $this->signature->branchFor([$from->id]);

            $deposit = Deposit::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $branchId,
                'document_no' => $this->numbers->next('DEP', $branchId),
                'kind_id' => $kind->id,
                'institution_id' => $institutionId,
                'institution' => $this->institutions->nameOf($institutionId)
                    ?? trim((string) ($data['institution'] ?? '')),
                'branch_name' => ($data['branch_name'] ?? '') ?: null,
                'reference_no' => ($data['reference_no'] ?? '') ?: null,
                'held_by' => $data['held_by'],
                /*
                 * ⓘ ঐচ্ছিকই থাকে — ব্যবসার নামে রাখা আমানতের কোনো
                 * "ব্যক্তি" নেই, আর `held_by` সেটা আগেই বলে দেয়।
                 * মালিকের নামে রাখা হলে তখন কে, সেটা তালিকা থেকে আসে।
                 */
                'person_id' => ($data['person_id'] ?? null) ?: null,
                'principal' => $data['principal'],
                'profit_rate' => ($data['profit_rate'] ?? '') !== '' ? $data['profit_rate'] : null,
                'return_word' => $data['return_word'] ?? 'interest',
                'opened_on' => $data['opened_on'],
                'matures_on' => ($data['matures_on'] ?? '') ?: null,

                /*
                 * ⭐ দুইটাই ডিফল্টসহ কলামে বসেছিল, কিন্তু ফর্ম থেকে
                 * কোনোদিন আসত না — ১৫ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ খালি এলে কলামের ডিফল্টই থাকে (কর ১০%, নবায়ন
                 * আসল ও মুনাফাসহ), তাই পুরনো আচরণ বদলায় না।
                 */
                'tax_rate' => ($data['tax_rate'] ?? '') !== '' ? $data['tax_rate'] : 10,
                'on_maturity' => ($data['on_maturity'] ?? '') ?: Deposit::RENEW_WITH_PROFIT,
                'instalment_amount' => $kind->takesInstalments() && ($data['instalment_amount'] ?? '') !== ''
                    ? $data['instalment_amount'] : null,
                'instalment_day' => $kind->takesInstalments() && ($data['instalment_day'] ?? '') !== ''
                    ? $data['instalment_day'] : null,
                'payout_account_id' => $kind->paysOut() ? ($data['payout_account_id'] ?? null) : null,
                'account_id' => $this->assetHead($data['held_by'])->id,
                'funded_from_account_id' => $from->id,

                /*
                 * কোন ধারের বিপরীতে বন্ধক -- খালি হলে জমাটা হাতের টাকা।
                 *
                 * ---- কেন মালিকের নিজের জমায় বন্ধক বসে না ----
                 * মালিক নিজের নামে যেটা রেখেছেন সেটা ব্যবসার সম্পদ নয়
                 * ([[Deposit::isBusinessAsset()]]), তাই ব্যবসার ধারের
                 * বিপরীতে ওটা বাঁধা দেখানো মানে ব্যবসার জামানত হিসেবে
                 * এমন কিছু গোনা যা ব্যবসার নয়।
                 */
                'pledged_to_loan_id' => ($data['held_by'] === Deposit::BUSINESS)
                    ? (($data['pledged_to_loan_id'] ?? '') ?: null)
                    : null,

                // ⭐ ব্যাংক ঋণের বিপরীতে বন্ধক — একই নিয়ম: কেবল ব্যবসার জমা, আর কেবল এই কোম্পানির চালু ব্যাংক ঋণ ([[liveFacility()]])
                'pledged_to_facility_id' => ($data['held_by'] === Deposit::BUSINESS)
                    ? $this->liveFacility($data['pledged_to_facility_id'] ?? null)
                    : null,

                'status' => Deposit::ACTIVE,
                'created_by' => auth()->id(),
            ]);

            $opened = $this->putMoneyIn($deposit, DepositMovement::OPENED, (string) $data['principal'], $from,
                (string) $data['opened_on'], null, ($data['instrument_no'] ?? '') ?: null);

            /*
             * ⛔ সই-এর আগে জমাটা "চালু" নয় — অডিট গ১, ৪ অক্টোবর ২০২৬। ⓘ চালু হলে তালিকা, মোট আর মেয়াদের
             * সতর্কতায় এমন টাকা গোনা হত যা এখনো ব্যাংকে যায়নি; শেষ সই পড়লে [[finishSigned()]] চালু করে।
             */
            if ($this->waits($opened)) {
                $deposit->forceFill(['status' => Deposit::AWAITING])->save();
            }

            return $deposit->fresh();
        });
    }

    /**
     * মাসের কিস্তি।
     *
     * ── কেন মূলধনটা সারিতে বাড়ে, চলাচল যোগ করে বের করা হয় না ────────
     * প্রতিবার যোগ করে বের করলে DPS-এর পাতা খুলতে ষাটটা সারি পড়তে হত,
     * আর তালিকার পর্দায় প্রতিটা DPS-এর জন্য একবার করে। সারিতে রাখা
     * সংখ্যাটা একই লেনদেনে বাড়ে, তাই দুইটা কোনোদিন আলাদা হয় না।
     *
     * @param  array<string, mixed>  $data
     */
    public function instalment(Deposit $deposit, array $data): DepositMovement
    {
        $this->assertOpen($deposit);

        if (! $deposit->kind->takesInstalments()) {
            throw ValidationException::withMessages([
                'amount' => __('finance::validation.deposit_takes_no_instalment'),
            ]);
        }

        return DB::transaction(function () use ($deposit, $data) {
            // ⛔ সারিতে তালা দিয়ে তাজা অবস্থা আবার — দ্বিতীয় ক্লিক টাকা আবার বসাত (চূড়ান্ত অডিট ⛔১১)
            $this->lockFresh($deposit);
            $this->assertOpen($deposit);

            $from = $this->money($data['money_account_id']);

            $movement = $this->putMoneyIn($deposit, DepositMovement::INSTALMENT,
                (string) $data['amount'], $from, (string) $data['moved_on'], $data['note'] ?? null,
                ($data['instrument_no'] ?? '') ?: null);

            // ⛔ সই-এর অপেক্ষার কিস্তি মূলধন বাড়ায় না — বাড়ায় শেষ সই ([[finishSigned()]])
            if (! $this->waits($movement)) {
                $deposit->forceFill([
                    'principal' => bcadd((string) $deposit->principal, (string) $data['amount'], 4),
                ])->save();
            }

            return $movement;
        });
    }

    /**
     * মুনাফা তোলা — মূলধন বাড়ে না।
     *
     * @param  array<string, mixed>  $data
     */
    public function payout(Deposit $deposit, array $data): DepositMovement
    {
        $this->assertOpen($deposit);

        return DB::transaction(function () use ($deposit, $data) {
            // ⛔ সারিতে তালা দিয়ে তাজা অবস্থা আবার — দ্বিতীয় ক্লিক টাকা আবার বসাত (চূড়ান্ত অডিট ⛔১১)
            $this->lockFresh($deposit);
            $this->assertOpen($deposit);

            $into = $this->money($data['money_account_id']);
            $amount = (string) $data['amount'];

            $voucher = $this->vouchers->create(
                [
                    'type' => Voucher::RECEIPT,
                    // ⛔ জমার শাখায় — হেডারের শাখায় নয় (লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[putMoneyIn()]])
                    'branch_id' => $deposit->branch_id,
                    'trx_date' => (string) $data['moved_on'],
                    'narration' => $data['note'] ?? __('finance::message.deposit_payout_narration', [
                        'no' => $deposit->document_no,
                        'where' => $deposit->institution,
                    ]),
                    'instrument_no' => ($data['instrument_no'] ?? '') ?: null,
                ],
                [
                    ['account_id' => $into->id, 'debit' => $amount, 'credit' => '0'],
                    // ⭐ ব্যাংক যা কেটে রেখেছে — উৎসে কর আর আবগারি শুল্ক নিজের খাতে; আয় মোট অর্জিত (প্র২, ৬ অক্টোবর ২০২৬)
                    ...$this->deductionLines($deposit, $data),
                    ['account_id' => $this->returnHead($deposit)->id, 'debit' => '0',
                        'credit' => bcadd($amount, $this->deducted($deposit, $data), 4)],
                ],
            );

            $this->signature->postOrHold($voucher, FinanceSignature::DEPOSIT, $amount);

            return $this->write($deposit, DepositMovement::PAYOUT, $amount, $into,
                (string) $data['moved_on'], $voucher->id, $data['note'] ?? null);
        });
    }

    /**
     * মেয়াদ শেষ, বা ভেঙে ফেলা।
     *
     * ── কেন প্রাপ্ত টাকাটা জিজ্ঞেস করা হয়, হিসাব করা হয় না ───────────
     * মেয়াদান্তে কত আসবে সেটা সূত্রে বসানো যায়, কিন্তু ব্যাংক যা দেয়
     * তা প্রায়ই আলাদা — উৎসে কর কাটা, আবগারি শুল্ক, আগে ভাঙলে জরিমানা।
     * হিসাব করে বসালে খাতা ব্যাংকের কাগজের সাথে মিলত না, আর প্রতিবার
     * কেউ হাতে সংশোধনী দিত।
     *
     * বাড়তিটা মুনাফা, ঘাটতিটা খরচ — দুইটাই সেদিনের সত্যি।
     *
     * @param  array<string, mixed>  $data
     */
    public function close(Deposit $deposit, array $data): DepositMovement
    {
        $this->assertOpen($deposit);
        $this->assertNotPledged($deposit);

        return DB::transaction(function () use ($deposit, $data) {
            // ⛔ সারিতে তালা দিয়ে তাজা অবস্থা আবার — দ্বিতীয় ক্লিক টাকা আবার বসাত (চূড়ান্ত অডিট ⛔১১)
            $this->lockFresh($deposit);
            $this->assertOpen($deposit);
            $this->assertNotPledged($deposit);

            $into = $this->money($data['money_account_id']);
            $received = (string) $data['amount'];
            $principal = (string) $deposit->principal;
            // ⓘ ভাঙানোয় জরিমানাও কাটা যায় ([[deductionLines()]])
            $data['__closing'] = true;

            $lines = [['account_id' => $into->id, 'debit' => $received, 'credit' => '0']];

            if ($deposit->isBusinessAsset()) {
                /* মূলধনটা সম্পদ খাত থেকে বেরিয়ে যায়, যতটা বসেছিল ততটাই */
                $lines[] = ['account_id' => $this->assetHead(Deposit::BUSINESS)->id,
                    'debit' => '0', 'credit' => $principal];

                // ⭐ ব্যাংক যা কেটে রেখেছে — কর, শুল্ক, জরিমানা নিজের নিজের খাতে; বাকিটা মুনাফা বা ঘাটতি (প্র২, ৬ অক্টোবর ২০২৬)
                array_push($lines, ...$this->deductionLines($deposit, $data));

                $extra = bcsub(bcadd($received, $this->deducted($deposit, $data), 4), $principal, 4);

                if (bccomp($extra, '0', 4) > 0) {
                    $lines[] = ['account_id' => $this->returnHead($deposit)->id,
                        'debit' => '0', 'credit' => $extra];
                }

                /*
                 * কম ফেরত এল — আগে ভাঙার জরিমানা, বা উৎসে কাটা কর।
                 * সুদ ব্যয়ে বসে, কারণ ওটাও টাকার দাম।
                 */
                if (bccomp($extra, '0', 4) < 0) {
                    $lines[] = ['account_id' => $this->head(StandardChart::INTEREST_EXPENSE)->id,
                        'debit' => bcmul($extra, '-1', 4), 'credit' => '0'];
                }
            } else {
                /*
                 * মালিকের কাগজ — মূলধনও মুনাফাও দুইটাই তাঁর। পুরোটা
                 * ব্যবসায় ঢুকলে তাঁর উত্তোলন ততটাই কমে।
                 */
                $lines[] = ['account_id' => $this->head(StandardChart::DRAWINGS)->id,
                    'debit' => '0', 'credit' => $received];

                // ⛔ মালিকের জমায় কাটা লিখলে ফেরায় — উপেক্ষা করলে মানুষ ভাবতেন কর খাতায় বসেছে
                $this->deductionLines($deposit, $data);
            }

            $voucher = $this->vouchers->create(
                [
                    'type' => Voucher::RECEIPT,
                    'branch_id' => $deposit->branch_id,
                    'trx_date' => (string) $data['moved_on'],
                    'narration' => $data['note'] ?? __('finance::message.deposit_closed_narration', [
                        'no' => $deposit->document_no,
                        'where' => $deposit->institution,
                    ]),
                    'instrument_no' => ($data['instrument_no'] ?? '') ?: null,
                ],
                $lines,
            );

            $held = $this->signature->postOrHold($voucher, FinanceSignature::DEPOSIT, $received);

            $movement = $this->write($deposit, DepositMovement::CLOSED, $received, $into,
                (string) $data['moved_on'], $voucher->id, $data['note'] ?? null);

            // ⛔ সই-এর আগে জমাটা "বন্ধ" নয় — বন্ধ করে শেষ সই ([[finishSigned()]])
            if (! $held) {
                $deposit->forceFill([
                    'status' => Deposit::CLOSED,
                    'closed_on' => $data['moved_on'],
                ])->save();
            }

            return $movement;
        });
    }

    /**
     * ভুল করে বসানো হয়েছিল — পুরোটা ফিরিয়ে নাও।
     *
     * ── কেন এটা "ভাঙা" নয় ───────────────────────────────────────────
     * ভাঙা একটা **ব্যবসায়িক ঘটনা**: ব্যাংক টাকা ফেরত দিয়েছে, আর সেটার
     * নিজের দাখিলা হয়। ভুল এন্ট্রিতে ব্যাংক কিছুই দেয়নি — জমাটা
     * কোনোদিন ছিলই না। ভাঙা দিয়ে সারালে খাতায় দুইটা মিথ্যা ঘটনা বসত:
     * একটা জমা যা হয়নি, আর একটা ফেরত যা আসেনি।
     *
     * ── কেন প্রতিটা ভাউচার আলাদা করে বাতিল ──────────────────────────
     * [[VoucherService::cancel()]] নিজেই উল্টো দাখিলা লেখে আর কাগজটা
     * বাতিল চিহ্নিত করে। এখানে হাতে একটা বিপরীত ভাউচার বানালে সেই
     * যুক্তিটা দুই জায়গায় থাকত, আর একদিন একটা বদলাত।
     *
     * ── কেন সারিটা থেকে যায় ─────────────────────────────────────────
     * নিয়ম ৫। মুছে ফেললে ছয় মাস পর "১১৬০ খাতে ২ লাখ ঢুকে বেরোল কেন"
     * প্রশ্নের উত্তরটা আর কোথাও থাকত না।
     */
    public function cancel(Deposit $deposit, string $reason): Deposit
    {
        if ($deposit->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.deposit_already_cancelled', [
                    'no' => $deposit->document_no,
                ]),
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => __('finance::validation.cancel_reason_needed'),
            ]);
        }

        // ⓘ জমার নিজের বাতিল — Accounts-এর পাহারা ([[UndoThePaperOfACancelledVoucher]]) এখানে থামায় না, জমা নিজেই অবস্থা বদলায়
        return DB::transaction(fn () => UndoThePaperOfACancelledVoucher::byFinance(function () use ($deposit, $reason) {
            $this->lockFresh($deposit);

            if ($deposit->isCancelled()) {
                throw ValidationException::withMessages([
                    'status' => __('finance::validation.deposit_already_cancelled', ['no' => $deposit->document_no]),
                ]);
            }

            /*
             * ⛔ জামানতের জমা বাতিল নয় — যে ঋণ বা সুবিধার জামানত, তা চালু থাকা পর্যন্ত (১৮ অক্টোবরের নিরীক্ষা ⚠️ হিসাব-অর্থ;
             * বাগ-সারাংশ খ-৫, ২ ডিসেম্বর ২০২৬)। ⚠️ আগে বাতিল করা যেত: খাতা থেকে জমা উঠে যেত, অথচ ব্যাংক টাকাটা আটকে রেখেছে —
             * স্থিতিপত্রে জামানত নেই, আর ঋণের পাতা বলত "জামানত আছে"। ঋণ শোধ বা সুবিধা বন্ধ হলে তবে বাতিল।
             */
            // ⓘ "বাঁধা কি না" একটাই নিয়ম — ভাঙানোর একই পাহারা ([[Deposit::isLocked()]], [[assertNotPledged()]])
            if ($deposit->isLocked()) {
                throw ValidationException::withMessages([
                    'status' => __('finance::validation.deposit_pledged_no_cancel', ['no' => $deposit->document_no]),
                ]);
            }

            // ⛔ ভাউচার শাখার দেয়াল ছাড়া — হেডারে অন্য শাখা থাকলে জমার ভাউচার "নেই" হয়ে বাতিল না হয়ে খাতায় থেকে যেত (১৩ অক্টোবর ২০২৬)
            foreach ($deposit->movements()->with(['voucher' => fn ($q) => $q->withoutGlobalScope('user-branch')])->get() as $movement) {
                $voucher = $movement->voucher;

                /*
                 * আগেই বাতিল হয়ে থাকতে পারে — কেউ হিসাবের পর্দা থেকে
                 * ভাউচারটা বাতিল করে থাকলে। তখন আবার বাতিল করলে সেবা
                 * ব্যতিক্রম ছুড়ত, আর গোটা কাজটা থেমে যেত অর্ধেক পথে।
                 */
                if ($voucher === null || $voucher->isCancelled()) {
                    continue;
                }

                $this->vouchers->cancel($voucher, __('finance::message.deposit_cancel_narration', [
                    'no' => $deposit->document_no,
                    'why' => $reason,
                ]));
            }

            /*
             * ⛔ মাসের অর্জিত মুনাফাও ফেরে — লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬। ⓘ আগে জমা বাতিল হত, অথচ তার মাসশেষের মুনাফা
             * (১১৬৫/৪৩১০) খাতায় থাকত — যে জমা কখনো ছিল না তার আয়; সইয়ের অপেক্ষার জমা পরে সই পেলে আবার বসত। ভাউচার বাতিল হলে
             * উল্টো দাখিলা আর মাসের সারি নিজে যায় ([[UndoThePaperOfACancelledVoucher]])।
             */
            $accruals = Voucher::acrossBranches()
                ->whereIn('id', DepositAccrual::query()->where('deposit_id', $deposit->id)->select('voucher_id'))
                ->where('status', '!=', DocumentStatus::CANCELLED)
                ->get();

            foreach ($accruals as $accrual) {
                $this->vouchers->cancel($accrual, __('finance::message.deposit_cancel_narration', [
                    'no' => $deposit->document_no,
                    'why' => $reason,
                ]));
            }

            $deposit->forceFill([
                'status' => Deposit::CANCELLED,
                'cancel_reason' => trim($reason),
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
            ])->save();

            return $deposit->fresh();
        }));
    }

    /**
     * কত টাকা সরিয়ে রাখা আছে — ব্যবসার আর মালিকের, আলাদা।
     *
     * ── কেন দুইটা যোগ একসাথে করা যায় না ────────────────────────────
     * একটা স্থিতিপত্রে আছে, অন্যটা নেই। এক সংখ্যায় দেখালে সেটা কোনো
     * রিপোর্টের সাথেই মিলত না।
     *
     * @return array{business: string, owner: string, count: int, maturing: int}
     */
    public function standing(?string $issuer = null): array
    {
        // ⛔ হেডারে বাছা শাখা — নিচের তালিকার একই সারি; আগে মোট সব শাখার, তালিকা এক শাখার (লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬)
        $rows = Deposit::query()->inViewedBranch()->open()
            ->when($issuer !== null, fn ($q) => $q->issuedBy($issuer))
            ->with('kind')->get();

        $business = '0.0000';
        $owner = '0.0000';
        $maturing = 0;

        foreach ($rows as $row) {
            if ($row->isBusinessAsset()) {
                $business = bcadd($business, (string) $row->principal, 4);
            } else {
                $owner = bcadd($owner, (string) $row->principal, 4);
            }

            $days = $row->daysToMaturity();

            if ($days !== null && $days <= 30) {
                $maturing++;
            }
        }

        return ['business' => $business, 'owner' => $owner,
            'count' => $rows->count(), 'maturing' => $maturing];
    }

    /**
     * টাকা ভেতরে গেল — খোলা আর কিস্তি দুইটারই একই দাখিলা।
     */
    private function putMoneyIn(Deposit $deposit, string $kind, string $amount,
        Account $from, string $on, ?string $note = null, ?string $reference = null): DepositMovement
    {
        $voucher = $this->vouchers->create(
            [
                'type' => Voucher::PAYMENT,
                /*
                 * ⛔ জমার শাখায় — লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬। ⓘ আগে খোলা, কিস্তি, মুনাফা আর ভাঙা হেডারের শাখায় বসত: ক শাখার
                 * জমা খ শাখা দেখানো অবস্থায় ভাঙলে ১১৬০ ক-তে +, খ-তে − থাকত, আর মুনাফাও খ-এর আয়ে।
                 */
                'branch_id' => $deposit->branch_id,
                'trx_date' => $on,
                'narration' => $note ?? __('finance::message.deposit_opened_narration', [
                    'no' => $deposit->document_no,
                    'where' => $deposit->institution,
                ]),
                'instrument_no' => $reference,
            ],
            [
                ['account_id' => $this->assetHead($deposit->held_by)->id,
                    'debit' => $amount, 'credit' => '0'],
                ['account_id' => $from->id, 'debit' => '0', 'credit' => $amount],
            ],
        );

        $this->signature->postOrHold($voucher, FinanceSignature::DEPOSIT, $amount);

        return $this->write($deposit, $kind, $amount, $from, $on, $voucher->id, $note);
    }

    private function write(Deposit $deposit, string $kind, string $amount, Account $money,
        string $on, ?int $voucherId, ?string $note = null): DepositMovement
    {
        return DepositMovement::query()->create([
            'company_id' => CompanyContext::id(),
            'deposit_id' => $deposit->id,
            'kind' => $kind,
            'amount' => $amount,
            'moved_on' => $on,
            'money_account_id' => $money->id,
            'voucher_id' => $voucherId,
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * টাকাটা কোন খাতে বসে — আর এটাই মালিকের প্রশ্নের উত্তর।
     *
     * ব্যবসার নামে হলে সম্পদ (১১৬০); মালিকের নামে হলে উত্তোলন (৩২০০),
     * কারণ ফার্ম সঞ্চয়পত্র কিনতেই পারে না — টাকাটা ব্যবসা থেকে বেরিয়ে
     * গেছে, আর কাগজটা কেবল জানার জন্য এখানে থাকে।
     */
    /**
     * ⛔ বন্ধকের ব্যাংক ঋণ — এই কোম্পানির আর চালু। ⓘ অন্য কোম্পানির বা বন্ধ ঋণের বিপরীতে বন্ধক লেখা যেত না-থাকা দায়ের জামানত,
     * আর জমাটা চিরদিন "আটকানো" দেখাত না, অথবা ভুল কোম্পানির পাতায় নামত।
     */
    private function liveFacility(mixed $id): ?int
    {
        if ($id === null || $id === '') {
            return null;
        }

        $facility = \App\Modules\Finance\Models\BankFacility::query()->live()->find($id);

        if ($facility === null) {
            throw ValidationException::withMessages([
                'pledged_to_facility_id' => __('finance::deposit_report.pledge_needs_live_facility'),
            ]);
        }

        return (int) $facility->id;
    }

    /**
     * ⭐ ব্যাংক নিজে জামানতের জমা ভাঙিয়ে ঋণ শোধ করল — অর্থ-মডিউলের পরিকল্পনা ৪.৫ (৬ অক্টোবর ২০২৬, সমন্বয়কের সিদ্ধান্ত প্র৫:
     * "জরিমানা খরচে, বাকি ঋণ শোধে")।
     *
     * ── দাখিলা ─────────────────────────────────────────────────────────────────
     *   Dr ঋণের খাত (যতটা ঋণে গেল)   ·   Dr টাকার খাত (ব্যাংক বাড়তিটা আমাদের দিলে)   ·   Dr কর / শুল্ক / জরিমানা ([[deductionLines()]])
     *   Cr ১১৬০ জমার আসল   ·   Cr ৪৩১০ বাকিটা মুনাফা — অথবা ঘাটতি হলে Dr ৫৩১০
     * ⓘ ভাউচারটা ঋণের নামে বাঁধা (`against_type` = ব্যাংক ঋণ), তাই ঋণের খাতা, বাকি আর কিস্তি নিজে থেকেই শোধটা দেখে
     * ([[BankFacilityService::ledgerRowsOf()]]); জমার চলাচলের সারিও এই ভাউচারে।
     *
     * ── ⛔ পাহারা ───────────────────────────────────────────────────────────────
     *   · কেবল ব্যবসার খোলা জমা, যেটা এই কোম্পানির চালু ব্যাংক ঋণে বাঁধা — বাঁধা থাকাটাই এই পথের কারণ, তাই [[close()]]-এর
     *     "বাঁধা জমা ভাঙানো যায় না" এখানে খাটে না
     *   · ঋণে যাওয়া টাকা সেই দিনের বাকির বেশি নয় ([[BankFacilityService::owedOn()]]) — বেশি হলে ব্যাংক বাড়তিটা আমাদের দেয়,
     *     সেটা আলাদা ঘরে
     *   · ছকের সই মানে (জমার ছক); সই পড়লে জমা বন্ধ ([[finishSigned()]])
     *
     * @param  array<string, mixed>  $data  moved_on, applied, remainder?, money_account_id?, source_tax?, excise_duty?, penalty?, note?
     */
    public function encashForLoan(Deposit $deposit, array $data): DepositMovement
    {
        return DB::transaction(function () use ($deposit, $data) {
            $this->lockFresh($deposit);
            $this->assertOpen($deposit);

            $facility = $deposit->pledged_to_facility_id === null ? null
                : \App\Modules\Finance\Models\BankFacility::query()->live()->find($deposit->pledged_to_facility_id);

            if ($facility === null || ! $deposit->isBusinessAsset()) {
                throw ValidationException::withMessages([
                    'applied' => __('finance::deposit_report.lien_needs_live_facility'),
                ]);
            }

            // ⓘ ঋণের খাত — মেয়াদি ঋণে দায়ের খাত, চলতি সীমায় (CC) ব্যাংকের নিজের হিসাব ([[BankFacilityService::accountOf()]]-এর একই নিয়ম)
            $loanAccount = $facility->isBalanceSheetDebt() ? $facility->liability_account_id : $facility->money_account_id;

            if ($loanAccount === null) {
                throw ValidationException::withMessages([
                    'applied' => __('finance::deposit_report.lien_needs_live_facility'),
                ]);
            }

            $on = (string) $data['moved_on'];
            $applied = bcadd((string) $data['applied'], '0', 4);
            $remainder = bcadd((string) (($data['remainder'] ?? '') ?: '0'), '0', 4);
            $owed = app(BankFacilityService::class)->owedOn($facility, $on);

            if (bccomp($applied, '0', 4) <= 0 || bccomp($applied, $owed, 4) > 0) {
                throw ValidationException::withMessages([
                    'applied' => __('finance::deposit_report.lien_applied_over_owed', ['owed' => \App\Core\Support\Money::format($owed)]),
                ]);
            }

            $data['__closing'] = true;
            $into = bccomp($remainder, '0', 4) > 0 ? $this->money($data['money_account_id'] ?? null) : null;
            $principal = (string) $deposit->principal;

            $lines = [['account_id' => (int) $loanAccount, 'debit' => $applied, 'credit' => '0']];

            if ($into !== null) {
                $lines[] = ['account_id' => $into->id, 'debit' => $remainder, 'credit' => '0'];
            }

            array_push($lines, ...$this->deductionLines($deposit, $data));
            $lines[] = ['account_id' => $this->assetHead(Deposit::BUSINESS)->id, 'debit' => '0', 'credit' => $principal];

            $extra = bcsub(bcadd(bcadd($applied, $remainder, 4), $this->deducted($deposit, $data), 4), $principal, 4);

            if (bccomp($extra, '0', 4) > 0) {
                $lines[] = ['account_id' => $this->returnHead($deposit)->id, 'debit' => '0', 'credit' => $extra];
            }

            if (bccomp($extra, '0', 4) < 0) {
                $lines[] = ['account_id' => $this->head(StandardChart::INTEREST_EXPENSE)->id, 'debit' => bcmul($extra, '-1', 4), 'credit' => '0'];
            }

            $voucher = $this->vouchers->create([
                'type' => Voucher::JOURNAL,
                'branch_id' => $deposit->branch_id,
                'trx_date' => $on,
                'narration' => $data['note'] ?? __('finance::deposit_report.lien_narration', [
                    'no' => $deposit->document_no, 'loan' => trim($facility->bank.' · '.$facility->document_no, ' ·'),
                ]),
                // ⓘ ঋণের নামে — ঋণের খাতা আর বাকি এই শোধ দেখে
                'against_type' => \App\Modules\Finance\Models\BankFacility::drillSourceType(),
                'against_id' => $facility->id,
            ], $lines);

            $held = $this->signature->postOrHold($voucher, FinanceSignature::DEPOSIT, bcadd($applied, $remainder, 4));

            $movement = DepositMovement::query()->create([
                'company_id' => CompanyContext::id(),
                'deposit_id' => $deposit->id,
                'kind' => DepositMovement::CLOSED,
                'amount' => bcadd($applied, $remainder, 4),
                'moved_on' => $on,
                'money_account_id' => $into?->id,
                'voucher_id' => $voucher->id,
                'note' => $data['note'] ?? null,
                'created_by' => auth()->id(),
            ]);

            // ⛔ সই-এর আগে জমাটা "বন্ধ" নয় — বন্ধ করে শেষ সই ([[finishSigned()]])
            if (! $held) {
                $deposit->forceFill(['status' => Deposit::CLOSED, 'closed_on' => $on])->save();
            }

            return $movement;
        });
    }

    /**
     * ⭐ ব্যাংক যা কেটে রেখেছে — উৎসে কর (অগ্রিম আয়কর, সম্পদ), আবগারি শুল্ক (ব্যাংক চার্জ), আগে ভাঙানোর জরিমানা (নিজের খরচ)।
     * সমন্বয়কের সিদ্ধান্ত প্র২, ৬ অক্টোবর ২০২৬: আগে সব একসাথে ৫৩১০-এ পড়ত, তাই কতটা কর ফেরতযোগ্য কেউ বলতে পারত না।
     *
     * ⛔ কেবল ব্যবসার জমায় — মালিকের নামের জমার কর মালিকের নিজের, ব্যবসার খাতায় নয়; সেখানে কোনো কাটা লিখলে ফেরায়।
     * ⓘ জরিমানা কেবল ভাঙানোয় ([[close()]]); মুনাফা তোলায় এলে ফেরায়।
     *
     * @param  array<string, mixed>  $data
     * @return list<array{account_id: int, debit: string, credit: string}>
     */
    private function deductionLines(Deposit $deposit, array $data): array
    {
        $heads = [
            'source_tax' => StandardChart::ADVANCE_INCOME_TAX,
            'excise_duty' => StandardChart::BANK_CHARGES,
            'penalty' => StandardChart::EARLY_BREAK_PENALTY,
        ];
        $lines = [];

        foreach ($heads as $field => $code) {
            $amount = bcadd((string) (($data[$field] ?? '') ?: '0'), '0', 4);

            if (bccomp($amount, '0', 4) < 0) {
                throw ValidationException::withMessages([$field => __('finance::deposit_report.deduction_negative')]);
            }

            if (bccomp($amount, '0', 4) === 0) {
                continue;
            }

            if (! $deposit->isBusinessAsset()) {
                throw ValidationException::withMessages([$field => __('finance::deposit_report.deduction_owner')]);
            }

            if ($field === 'penalty' && ! ($data['__closing'] ?? false)) {
                throw ValidationException::withMessages([$field => __('finance::deposit_report.penalty_only_on_close')]);
            }

            $lines[] = ['account_id' => $this->chartHead($code)->id, 'debit' => $amount, 'credit' => '0'];
        }

        return $lines;
    }

    /** @param  array<string, mixed>  $data */
    private function deducted(Deposit $deposit, array $data): string
    {
        return array_reduce($this->deductionLines($deposit, $data), fn (string $sum, array $l) => bcadd($sum, $l['debit'], 4), '0');
    }

    /** ছকের খাত — না থাকলে (পুরনো কোম্পানি) ছক একবার বসিয়ে নেয়; [[StandardChart::install()]] কেবল যা নেই তা-ই বসায় */
    private function chartHead(string $code): Account
    {
        if (StandardChart::find($code) === null) {
            app(StandardChart::class)->install();
        }

        return $this->head($code);
    }

    private function assetHead(string $heldBy): Account
    {
        return $this->head($heldBy === Deposit::OWNER
            ? StandardChart::DRAWINGS
            : StandardChart::DEPOSITS_AND_INVESTMENTS);
    }

    /** মুনাফা কোথায় বসে — ব্যবসার হলে আয়, মালিকের হলে উত্তোলন কমা। */
    private function returnHead(Deposit $deposit): Account
    {
        return $this->head($deposit->isBusinessAsset()
            ? StandardChart::INTEREST_INCOME
            : StandardChart::DRAWINGS);
    }

    // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
    // ⓘ ১১৩৫-এ অন্য খাত বসা থাকলে (লাইভ UB) কেবল উৎসে কর কাটা থাকলেই থামে — শূন্য কাটায় [[deductionLines()]] খোঁজেই না
    private function head(string $code): Account
    {
        return StandardChart::accountFor($code);
    }

    /**
     * টাকার খাত — মাথা নয়, আর সত্যিই নগদ বা ব্যাংক।
     */
    private function money(mixed $id, string $field = 'money_account_id'): Account
    {
        // ⛔ টাকার খাতই — নগদ, ব্যাংক বা MFS (অডিট ম২৩); আগে যেকোনো খাত থেকে "জমা" খোলা যেত
        return $this->signature->moneyAccount($id, $field);
    }

    /**
     * ⭐ শেষ সই পড়ল — অপেক্ষার চলাচলটা খাতায়, আর তার ফল জমার সারিতে ([[FinishTheFinancePaperOnTheLastSignature]])।
     *
     * ⓘ খোলা হলে জমাটা চালু, কিস্তি হলে মূলধন বাড়ে, ভাঙা হলে বন্ধ — ঠিক যা সই না থাকলে সাথে সাথে হত।
     */
    public function finishSigned(Voucher $voucher): void
    {
        DB::transaction(function () use ($voucher): void {
            $movement = DepositMovement::query()->where('voucher_id', $voucher->id)->first();

            if ($movement === null) {
                return;
            }

            $deposit = $movement->deposit;
            $this->lockFresh($deposit);
            $this->lockFresh($voucher);

            if (! $voucher->isDraft() || $deposit->isCancelled()) {
                return;
            }

            /*
             * ⛔ জমাটা এর মধ্যে বন্ধ হয়ে গেলে খোলা ছাড়া কিছুই বসে না — Finance লাইন-নিরীক্ষা, ১৩ অক্টোবর ২০২৬ (ec)। ⓘ আগে দুটো
             * অপেক্ষার ভাঙায় দুটো সই পড়লে দুটোই বসত: ১১৬০ থেকে দুবার মূলধন বেরোত।
             */
            if ($movement->kind !== DepositMovement::OPENED && $deposit->status !== Deposit::ACTIVE) {
                throw ValidationException::withMessages([
                    'status' => __('finance::validation.deposit_already_closed', ['no' => $deposit->document_no]),
                ]);
            }

            $this->vouchers->post($voucher);

            match ($movement->kind) {
                DepositMovement::OPENED => $deposit->status === Deposit::AWAITING
                    ? $deposit->forceFill(['status' => Deposit::ACTIVE])->save() : null,
                DepositMovement::INSTALMENT => $deposit->forceFill([
                    'principal' => bcadd((string) $deposit->principal, (string) $movement->amount, 4),
                ])->save(),
                DepositMovement::CLOSED => $deposit->forceFill([
                    'status' => Deposit::CLOSED,
                    'closed_on' => $movement->moved_on,
                ])->save(),
                default => null,
            };
        });
    }

    /**
     * ⭐ সইকারী "না" বললেন — খসড়া ভাউচার বাতিল। ⓘ খোলাটাই "না" হলে জমাটা কোনোদিন ছিল না, তাই বাতিল।
     */
    public function dropRefused(Voucher $voucher, string $reason): void
    {
        DB::transaction(function () use ($voucher, $reason): void {
            $movement = DepositMovement::query()->where('voucher_id', $voucher->id)->first();
            $this->lockFresh($voucher);

            if (! $voucher->isDraft()) {
                return;
            }

            $this->vouchers->cancel($voucher, $reason);

            $deposit = $movement?->deposit;

            if ($deposit !== null && $movement->kind === DepositMovement::OPENED && $deposit->status === Deposit::AWAITING) {
                $deposit->forceFill([
                    'status' => Deposit::CANCELLED,
                    'cancel_reason' => $reason,
                    'cancelled_at' => now(),
                ])->save();
            }
        });
    }

    /** চলাচলের ভাউচারটা কি সই-এর অপেক্ষায় (খসড়া)? */
    private function waits(DepositMovement $movement): bool
    {
        // ⓘ শাখার দেয়াল ছাড়া — ভাউচার জমার শাখায়, হেডারে অন্য শাখা থাকলেও অবস্থাটা সত্যি
        return Voucher::acrossBranches()->whereKey($movement->voucher_id)->value('status') === DocumentStatus::DRAFT;
    }

    /**
     * ⛔ ঋণের বিপরীতে বাঁধা জমা ভাঙা যায় না — অডিট ম২৩, ৪ অক্টোবর ২০২৬।
     *
     * ⓘ পর্দা আগে থেকেই বলত *"ভাঙা যাবে না"* ([[Deposit::isLocked()]]), অথচ সেবা ভাঙতে দিত — ব্যাংক যে টাকা
     * জামানত হিসেবে ধরে রেখেছে, খাতায় সেটা নগদে ফিরে আসত।
     */
    private function assertNotPledged(Deposit $deposit): void
    {
        if ($deposit->isLocked()) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.deposit_is_pledged', ['no' => $deposit->document_no]),
            ]);
        }
    }

    /**
     * চালু না হলে আর কিছু করা যায় না।
     *
     * বাতিল আর চুকে যাওয়া — দুইটার বার্তা আলাদা, কারণ ব্যবহারকারীর
     * পরের পদক্ষেপও আলাদা: চুকে যাওয়াটায় করার কিছু নেই, বাতিলটায়
     * সম্ভবত নতুন করে ঠিক সারিটা বসাতে হবে।
     */
    private function assertOpen(Deposit $deposit): void
    {
        if ($deposit->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.deposit_already_cancelled', [
                    'no' => $deposit->document_no,
                ]),
            ]);
        }

        if ($deposit->status !== Deposit::ACTIVE) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.deposit_already_closed', ['no' => $deposit->document_no]),
            ]);
        }

        /*
         * ⛔ একটা চলাচল সই-এর অপেক্ষায় থাকলে আরেকটা নয় — অডিট গ১, ৪ অক্টোবর ২০২৬। ⓘ অপেক্ষার ভাঙার পাশে
         * নতুন কিস্তি বসলে সই পড়ার পর টাকাটা একটা বন্ধ জমায় ঢুকত।
         */
        $waiting = DepositMovement::query()
            ->where('deposit_id', $deposit->id)
            ->whereHas('voucher', fn ($v) => $v->withoutGlobalScope('user-branch')->where('status', DocumentStatus::DRAFT))
            ->exists();

        if ($waiting) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.awaits_signature_first'),
            ]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function assertSane(DepositKind $kind, array $data): void
    {
        if (bccomp((string) ($data['principal'] ?? '0'), '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'principal' => __('finance::validation.deposit_must_be_positive'),
            ]);
        }

        if (! in_array($data['held_by'] ?? '', [Deposit::BUSINESS, Deposit::OWNER], true)) {
            throw ValidationException::withMessages([
                'held_by' => __('finance::validation.unknown_holder'),
            ]);
        }

        /*
         * সঞ্চয়পত্র ব্যবসার নামে কেনা যায় না — আইনেই পারে না।
         *
         * ── কেন এটা পর্দার সতর্কবার্তা নয়, সেবার বাধা ────────────────
         * ভুলটা ধরা পড়ে অডিটে, এক বছর পরে, যখন স্থিতিপত্রে এমন একটা
         * সম্পদ বসে আছে যা ব্যবসার নয়। ততদিনে ওই সংখ্যাটা দিয়ে ঋণের
         * আবেদন হয়ে গেছে।
         */
        if ($kind->personal_only && ($data['held_by'] ?? '') === Deposit::BUSINESS) {
            throw ValidationException::withMessages([
                'held_by' => __('finance::validation.kind_is_personal_only', ['kind' => $kind->name()]),
            ]);
        }

        if ($kind->paysOut() && ($data['payout_account_id'] ?? null) === null) {
            throw ValidationException::withMessages([
                'payout_account_id' => __('finance::validation.payout_account_needed'),
            ]);
        }
    }
}
