<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Contracts\SettledByAVoucher;
use App\Core\Contracts\SettlementTerms;
use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\Drill\DrillResolver;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\DataScope;
use App\Core\Services\OpenPeriod;
use App\Core\Services\PartyRegistry;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\RevisionKeeper;
use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Core\Support\DateFormat;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\Branch;
use App\Models\DocumentRevision;
use App\Models\FinancialYear;
use App\Models\IssuedNumber;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Accounts\Events\VoucherCancelled;
use App\Modules\Accounts\Events\VoucherPosted;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\BankStatementMatch;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\InterCompanyTransfer;
use App\Modules\Accounts\Models\ComplianceObligation;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Models\VoucherLine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ভাউচার লেখা, পোস্ট করা ও বাতিল করা।
 *
 * পাঁচ ধরনের ফর্ম আলাদা, কিন্তু নিয়ম এক জায়গায়। DMS-এ প্রতিটা ভাউচারের
 * নিজের কন্ট্রোলারে নিজের পোস্টিং লেখা ছিল, আর সেই কারণেই "প্রতিটা কন্ট্রা
 * উল্টো দিকে বসত" — এক জায়গার ভুল, যা ধরা পড়েছিল অনেক পরে। এখানে
 * দিকটা একবারই ঠিক করা হয়, আর পাঁচটা ধরনই সেই একই পথে যায়।
 */
final class VoucherService
{
    // ⭐ লেখক ≠ পাকাকারী — অংশ ৩গ ([[writerMayNotPost()]])
    public const MAKER_CHECKER = 'accounts.voucher_maker_checker';

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly PostingEngine $posting,
    ) {}

    /**
     * খসড়া হিসেবে তৈরি — লেজারে কিছুই বসে না।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function create(array $data, array $lines, bool $byHand = false): Voucher
    {
        return DB::transaction(function () use ($data, $lines, $byHand) {
            $type = $this->assertType($data['type'] ?? null);

            $this->assertNoChequeReceived($type, $data['instrument'] ?? null);

            // ⓘ ধরনের ছাঁচ কেবল হাতে লেখা ভাউচারে — ব্যবস্থার নিজের পোস্টিং (নগদ গণনার ঘাটতি, আন্তঃকোম্পানি, ভাড়ার জমা…) তার সেবার ছাঁচ মানে
            if ($byHand) {
                $this->assertTemplate($type, $lines, [$data['party_type'] ?? null, $data['party_id'] ?? null]);
            }

            $trxDate = Carbon::parse($data['trx_date']);
            $year = $this->resolveFinancialYear($trxDate);

            // ⛔ শাখা আগে ঠিক ([[branchOfTheVoucher()]]), তারপর সেই শাখার সিরিজ থেকে নম্বর — আগে নম্বর আসত উপরের শাখার সিরিজ থেকে, ভাউচার যে শাখারই হোক (ec, ১৯ অক্টোবর ২০২৬)
            $branchId = $this->branchOfTheVoucher($data, $lines, $byHand);

            // নম্বর ট্রানজেকশনের ভেতরে — সেভ ব্যর্থ হলে নম্বরটাও ফিরে যায়,
            // নাহলে প্রতিটা ব্যর্থ চেষ্টায় সিরিজে একটা ফাঁক থাকত
            $documentNo = $this->numbers->next(Voucher::DOC_TYPES[$type], $branchId);

            $voucher = Voucher::create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $branchId,
                'financial_year_id' => $year->id,
                'type' => $type,
                'document_no' => $documentNo,
                'trx_date' => $trxDate->toDateString(),

                /*
                 * ⚠️ প্রতিটা ঘর **হাতে লেখা**, `...$data` নয় — আর সেটাই
                 * এই মেথডের পাহারা: অনুরোধে যা-ই আসুক, খাতায় কেবল এই
                 * তালিকার ঘরগুলোই বসে। নতুন ঘর যোগ করলে এখানে এক লাইন
                 * লিখতেই হবে, আর সেই বাধ্যবাধকতাটাই ইচ্ছাকৃত।
                 *
                 * ⛔ ১৪ সেপ্টেম্বর ২০২৬-এ ঠিক এখানেই হোঁচট: মালিকের চাওয়া
                 * পাঁচটা নতুন ঘর যাচাইয়ে ছিল, ফর্মে ছিল, কলামও ছিল —
                 * কিন্তু এই তালিকায় না থাকলে সেগুলো নীরবে হারিয়ে যেত।
                 * `update()` স্প্রেড করে বলে সম্পাদনায় বসত, তৈরিতে নয় —
                 * অর্থাৎ ভুলটা ধরা পড়ত কেবল "নতুন ভাউচারে ব্যাংকের নাম
                 * থাকে না, কিন্তু এডিট করলে বসে" এই অদ্ভুত অভিযোগে।
                 */
                'ref_date' => $data['ref_date'] ?? null,
                'party_type' => $data['party_type'] ?? null,
                'party_id' => $data['party_id'] ?? null,
                'money_category_id' => $data['money_category_id'] ?? null,
                'money_subcategory_id' => $data['money_subcategory_id'] ?? null,
                'charge_amount' => $data['charge_amount'] ?? 0,

                /*
                 * ⭐ এই রসিদটা কোন নথি নিষ্পন্ন করছে।
                 *
                 * ⓘ অর্থ মডিউল থেকে "টাকা এসেছে" চাপলে রসিদের পর্দাটা
                 * এই দুইটা ঘর আগে থেকে ভরা অবস্থায় খোলে, আর পোস্ট হলে
                 * ঐ নথিটা আর খসড়া থাকে না — এক সত্যের একটাই উৎস।
                 */
                'against_type' => $data['against_type'] ?? null,
                'against_id' => $data['against_id'] ?? null,

                /*
                 * ⓘ কোথা থেকে এল — কেবল সেবা থেকে ভরা হয় (কাউন্টার)।
                 * ⚠️ ফর্মের যাচাইয়ে ঘরটা নেই, তাই কেউ হাতে পাঠিয়ে
                 * কাউন্টারের নিয়মে ঢুকতে পারে না।
                 */
                'origin' => $data['origin'] ?? null,
                'narration' => $data['narration'] ?? null,
                'instrument' => $data['instrument'] ?? null,
                'instrument_no' => $data['instrument_no'] ?? null,
                'instrument_date' => $data['instrument_date'] ?? null,
                'from_bank' => $data['from_bank'] ?? null,
                'from_account_no' => $data['from_account_no'] ?? null,

                /*
                 * ── ⛔ একই ভুল, দ্বিতীয়বার — ১৫ সেপ্টেম্বর ২০২৬ ─────────
                 * উপরের মন্তব্যটা ঠিক এই ফাঁদের কথাই বলেছিল, আর তবু
                 * ১৪ তারিখে যোগ হওয়া **বারোটা ঘরের একটাও** এই তালিকায়
                 * বসানো হয়নি।
                 *
                 * ⚠️ ফল হুবহু যা লেখা ছিল: ঘরগুলো ফর্মে আছে, যাচাইয়ে
                 * আছে, কলামও আছে — কিন্তু **নতুন ভাউচারে সেভ হয় না**।
                 * সম্পাদনায় বসে, কারণ `update()` স্প্রেড করে। ⓘ তাই
                 * অভিযোগটা হত ঐ অদ্ভুত আকারেই: "নতুন রসিদে ওয়ালেট
                 * থাকে না, কিন্তু এডিট করলে বসে"।
                 *
                 * ⭐ ধরা পড়েছে মালিক নমুনা আর পর্দা পাশাপাশি রেখে
                 * দেখানোয়, কোনো টেস্টে নয়।
                 */
                'carried_by' => $data['carried_by'] ?? null,
                'moved_at' => $data['moved_at'] ?? null,
                'note_counts' => $data['note_counts'] ?? null,
                'wallet' => $data['wallet'] ?? null,
                'wallet_medium' => $data['wallet_medium'] ?? null,
                'counterparty_phone' => $data['counterparty_phone'] ?? null,
                'charge_borne_by' => $data['charge_borne_by'] ?? 'us',
                'transfer_mode_id' => $data['transfer_mode_id'] ?? null,
                'from_branch' => $data['from_branch'] ?? null,
                'from_account_name' => $data['from_account_name'] ?? null,
                'deposit_slip_no' => $data['deposit_slip_no'] ?? null,
                'lands_on' => $data['lands_on'] ?? null,
                'value_date' => $data['value_date'] ?? null,
                'reverse_on' => $data['reverse_on'] ?? null,
                // ⭐ মাসশেষের সমন্বয় — কেবল জাবেদায়; অন্য ধরনে দাগ বসে না (ভাউচারের পরিকল্পনা ৩ঘ, ৭ অক্টোবর ২০২৬)
                'is_adjusting' => $type === Voucher::JOURNAL && (bool) ($data['is_adjusting'] ?? false),
                // ⓘ কেবল ব্যবস্থার উল্টো জাবেদা বসায় ([[AdjustingReversals]]) — পর্দার নিয়মে ঘরটা নেই
                'reversal_of_id' => $data['reversal_of_id'] ?? null,

                /*
                 * ── খরচ ভাউচারের নিজের ছয়টা, ১৫ সেপ্টেম্বর ২০২৬ ────────
                 * নমুনার চৌদ্দটা ঘরের মধ্যে এগুলোই ভাউচারের সারিতে বসে;
                 * বাকিগুলো হয় আগে থেকেই ছিল, নয় আলাদা টেবিলে
                 * ([[VoucherBillShare]])।
                 */
                'cost_centre_id' => $data['cost_centre_id'] ?? null,
                'expense_account_id' => $data['expense_account_id'] ?? null,
                'bill_no' => $data['bill_no'] ?? null,
                // ⭐ খরচের ভাউচার ১০০% (ভাগ C) — বিলের তারিখ, বাকির শেষ দিন, যে কর্মী টাকা দিলেন
                'bill_date' => $data['bill_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'employee_id' => $data['employee_id'] ?? null,

                /*
                 * ⛔ এই দুইটা তিন দিন পর্দায় ছিল আর কখনো সেভ হত না —
                 * কলাম না থাকায় Eloquent চুপচাপ ফেলে দিত।
                 */
                'payee_type_id' => $data['payee_type_id'] ?? null,
                'payee_name' => $data['payee_name'] ?? null,
                'gross_amount' => $data['gross_amount'] ?? null,
                'ait_amount' => $data['ait_amount'] ?? 0,
                'vds_amount' => $data['vds_amount'] ?? 0,
                // ⭐ কম-বেশি — ছাড় বা রাউন্ডিং (দফা ৪; cb-ma-5); অঙ্ক না থাকলে ধরনও নয়
                'difference_kind' => bccomp((string) ($data['difference_amount'] ?? '0'), '0', 4) > 0 ? ($data['difference_kind'] ?? null) : null,
                'difference_amount' => $data['difference_amount'] ?? 0,

                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            $this->replaceLines($voucher, $lines);
            $this->allocate($voucher, $data);

            // ইস্যু করা নম্বরটা কোন ভাউচারে বসল — "RV-০০০৭ কার" প্রশ্নের উত্তর
            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update([
                    'source_type' => Voucher::SOURCE_TYPES[$type],
                    'source_id' => $voucher->id,
                ]);

            return $voucher->fresh(['lines']);
        });
    }

    /**
     * এই খরচটা কোন কোন চালানের ঘাড়ে — আর কার কতটা।
     *
     * ── ⭐ কেন "replace", "add" নয় ───────────────────────────────────
     * সম্পাদনার সময় ব্যবহারকারী একটা চালানের টিক তুলে নিতে পারেন।
     * ⓘ কেবল যোগ করলে তোলা টিকটা সারিতে থেকে যেত, আর ঐ মালের দামে
     * একটা খরচ বসে থাকত যেটা কেউ আর চায় না।
     *
     * ── ⚠️ শূন্য ভাগ বাদ ────────────────────────────────────────────
     * টিক দেওয়া কিন্তু অঙ্ক না লেখা মানে ব্যবহারকারী এখনো ঠিক করেননি।
     * ⛔ শূন্য টাকার সারি রাখলে চালানটা "খরচ বসেছে" দেখাত, অথচ কিছুই
     * বসেনি — আর পরেরবার সে চালানটা ছাঁকনিতে লুকিয়ে যেত।
     *
     * @param  list<array<string, mixed>>  $shares
     */
    public function replaceBillShares(Voucher $voucher, array $shares, string $basis = 'qty'): void
    {
        $voucher->billShares()->delete();

        $keep = [];

        foreach ($shares as $row) {
            $billId = (int) ($row['purchase_bill_id'] ?? 0);
            $amount = (string) ($row['share_amount'] ?? '0');

            if ($billId === 0 || bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            // ⓘ একই চালান দুই সারিতে — যোগ করে একটা (টেবিলে এক ভাউচারে এক চালান একবারই)
            $keep[$billId] = bcadd($keep[$billId] ?? '0', $amount, 4);
        }

        $this->assertSharesFit($voucher, $keep);

        foreach ($keep as $billId => $amount) {
            $voucher->billShares()->create([
                'purchase_bill_id' => $billId,
                'share_amount' => $amount,
                'basis' => $basis,
            ]);
        }
    }

    /**
     * ⛔ চালানের ভাগ ভাউচারের খরচের বেশি নয়, আর বাতিল বা অন্য কোম্পানির চালানে নয় — Accounts-Finance অডিট ম৫, ৪ অক্টোবর ২০২৬।
     *
     * ⚠️ আগে যা আসত তাই বসত: ১,০০০ টাকার গাড়িভাড়া দুই চালানে ৮০০ + ৮০০ ভাগ হত, আর মালের দামে ১,৬০০ উঠত; বাতিল চালানেও
     * ভাগ বসত, যে মাল কখনো আসেনি তার দামে খরচ। ⓘ সীমা = খরচের অঙ্ক — পরিশোধ আর খরচে চার্জ বাইরে যোগ হয়
     * ([[paidWithCharge()]]), তাই ডেবিটের মোট থেকে চার্জ বাদ।
     *
     * @param  array<int, string>  $shares  চালান → অঙ্ক
     */
    private function assertSharesFit(Voucher $voucher, array $shares): void
    {
        if ($shares === []) {
            return;
        }

        $bills = DB::table('pur_bills')
            ->where('company_id', CompanyContext::id())
            ->whereNull('deleted_at')
            ->whereIn('id', array_keys($shares))
            ->get(['id', 'document_no', 'status'])
            ->keyBy('id');

        foreach (array_keys($shares) as $billId) {
            $bill = $bills->get($billId);

            if ($bill === null || $bill->status === DocumentStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'bill_shares' => __('accounts::validation.share_on_a_dead_bill', ['no' => $bill->document_no ?? '#'.$billId]),
                ]);
            }
        }

        // ⓘ নতুন করে — সম্পাদনার পথে হাতের মডেলে আগের সারি থাকে
        $voucher->load('lines');
        $ceiling = $voucher->totals()['debit'];

        if (in_array($voucher->type, [Voucher::PAYMENT, Voucher::EXPENSE], true)) {
            $ceiling = bcsub($ceiling, (string) ($voucher->charge_amount ?? '0'), 4);
        }

        $total = array_reduce($shares, fn (string $sum, string $amount) => bcadd($sum, $amount, 4), '0');

        if (bccomp($total, $ceiling, 4) > 0) {
            throw ValidationException::withMessages([
                'bill_shares' => __('accounts::validation.shares_over_the_expense', [
                    'shared' => Money::format($total),
                    'amount' => Money::format($ceiling),
                ]),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function update(Voucher $voucher, array $data, array $lines, bool $byHand = false): Voucher
    {
        // ⛔ অন্য কাগজের ভাউচার এখান থেকে বদলায় না ([[ownerOf()]]; [[AnotherPapersVoucherIsNotTouchedHereTest]])
        if ($byHand && ($owner = $this->ownerOf($voucher)) !== null) {
            throw ValidationException::withMessages(['status' => __('accounts::revision.owned_elsewhere', ['no' => $voucher->document_no, 'module' => $owner])]);
        }

        $this->assertEditable($voucher);

        $this->assertNoChequeReceived($voucher->type,
            array_key_exists('instrument', $data) ? $data['instrument'] : $voucher->instrument);

        if ($byHand) {
            $this->assertTemplate((string) $voucher->type, $lines, [
                array_key_exists('party_type', $data) ? $data['party_type'] : $voucher->party_type,
                array_key_exists('party_id', $data) ? $data['party_id'] : $voucher->party_id,
            ]);
        }

        return DB::transaction(function () use ($voucher, $data, $lines) {
            /*
             * ⛔ তালা দিয়ে অবস্থা আবার — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[APostedVoucherKeepsItsLinesTest]])। ⓘ উপরের দেখা
             * হাতের কপিতে: একই মুহূর্তে অন্যজন পাকা করলে এই সম্পাদনা পাকা ভাউচারের সারি বদলে দিত, খাতা আগের অঙ্কেই — কাগজ আর খাতা দুই কথা।
             * ⓘ [[post()]] আর [[cancel()]]-এর একই ধাঁচ ([[lockedStatus()]])।
             */
            $voucher->setAttribute('status', $this->lockedStatus($voucher));
            $this->assertEditable($voucher);

            return $this->writeHeaderAndLines($voucher, $data, $lines);
        });
    }

    /**
     * লেজারে বসানো।
     *
     * এখান থেকেই ভাউচারটা আসল হয়ে ওঠে — তার আগ পর্যন্ত সেটা শুধু একটা
     * খসড়া, কোনো হিসাবে নেই। PostingEngine নিজেই দেখে ডেবিট-ক্রেডিট
     * মিলছে কি না, বছর খোলা আছে কি না, আর আগে বসানো হয়েছে কি না।
     */
    /**
     * @param  bool  $byHand  ⓘ মানুষ ভাউচারের পর্দা থেকে পাকা করছেন ([[VoucherController]]) — লেখক ≠ পাকাকারী কেবল তখন
     *                        ([[assertAnotherHandPosts()]]); সিস্টেমের এক ধাপে লেখা-পাকা ভাউচার আর শেষ সইয়ের পরে
     *                        নিজে-পাকা আগের মতো।
     */
    public function post(Voucher $voucher, bool $byHand = false): Voucher
    {
        // ⛔ অন্য কাগজের ভাউচার হাতে পাকা নয় — নিজের পথে, নিজের সইয়ে ([[ownerOf()]]; [[AnotherPapersVoucherIsNotTouchedHereTest]])
        if ($byHand) {
            $this->refuseIfOwnedElsewhere($voucher);
        }

        if ($voucher->isPosted()) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.already_posted', ['no' => $voucher->document_no]),
            ]);
        }

        // ⚠️ নিয়মের আগে লেখা খসড়াও — টাকা খাতায় ওঠে ঠিক এই মুহূর্তে
        $this->assertNoChequeReceived($voucher->type, $voucher->instrument);

        if ($voucher->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.cancelled_cannot_post'),
            ]);
        }

        if ($byHand) {
            $this->assertAnotherHandPosts($voucher);
        }

        $voucher->load('lines.account');

        $this->assertLinesArePostable($voucher);
        $this->assertNoChequeInHandByHand($voucher);
        $this->assertCashLandsInOwnTill($voucher);
        $this->assertTheWayMatchesTheAccount($voucher);
        $this->assertPayeeBankIsSigned($voucher);
        // ⛔ ছাড় বা ৳০.৫০-এর বেশি রাউন্ডিং — মালিকের সই ঠিক এই কাগজে না থাকলে খাতায় নয় ([[VoucherApproval::assertDifferenceSigned()]]; cb-ma-5)
        app(VoucherApproval::class)->assertDifferenceSigned($voucher);

        /*
         * ── হেডারের পক্ষ কোন কোন সারিতে নামবে ────────────────────────
         *
         * ⚠️ আগে এখানে কোনো শর্ত ছিল না: `$line->party_type ??
         * $voucher->party_type` — অর্থাৎ **হেডারে পক্ষ থাকলে সেটা
         * প্রতিটা সারিতে বসত**।
         *
         * ⛔ উদ্দেশ্যটা ভালো ছিল — একটা সাধারণ ভাউচারে "কার সাথে
         * লেনদেন" একবার লিখলেই যেন সব সারিতে পৌঁছায়। কিন্তু ফলটা ছিল:
         *
         *     Dr ৫১০০  খরচের খাত   →  ⛔ সরবরাহকারীর নাম বসে যেত
         *     Cr ২১১১  প্রদেয়       →  ✅ ঠিক
         *     Cr ১১০১  নগদ          →  ⛔ নগদেরও একটা "মালিক" হয়ে যেত
         *
         * ⚠️ **নগদ বা খরচের খাত কারো নামে বসে থাকে না।** ওখানে পক্ষ
         * বসলে "এই সরবরাহকারীর সাথে লেনদেন" খুঁজলে **টাকার চলাচলও উঠে
         * আসত**, আর বকেয়ার অঙ্ক দ্বিগুণ দেখাত — একই টাকা একবার দেনার
         * সারিতে, আরেকবার নগদের সারিতে।
         *
         * ⭐ প্রশ্নটা "কোন পথে এল" নয়, **"এই খাতটা কি কারো নামে বসে
         * থাকে"**। পাওনা ও দেনা ছাড়া কোনো খাতের মালিক থাকে না — তাই
         * শর্তটা খাত ধরে, ভাউচারের ধরন ধরে নয়।
         *
         * ⓘ কেন এটা এতদিন ধরা পড়েনি: হেডারের পক্ষের ঘরটা কোনো পর্দা
         * ব্যবহার করত না (৪ সেপ্টেম্বর ২০২৬-এ মাপা — পক্ষসহ পোস্ট করা
         * ভাউচার **শূন্য**)। বাকিতে খরচের পর্দাই তার প্রথম ব্যবহারকারী,
         * আর সেদিনই সুপ্ত বাগটা জাগত।
         *
         * ⛔ শর্তটা তুলে দিলে ঠিক ওই তিন লাইনের ছবিটাই ফিরে আসবে।
         */
        $ownable = $this->accountsThatHoldAParty();

        // ⛔ নিয়মের আগে অন্য শাখায় লেখা খসড়াও এখানে থামে ([[assertPartyInItsBranch()]])
        if ($byHand) {
            $this->assertPartyInItsBranch($voucher, $ownable);
        }

        $try = 0;

        /*
         * ⭐ খাতার শিকলের মাথায় দুই পোস্ট একসাথে — একটা deadlock (1213) বা lock-wait (1205) পেলে পুরো লেনদেন আবার, সবচেয়ে বাইরের
         *   স্তরেই ([[PostingEngine::DEADLOCK_ATTEMPTS]]; abos-64 ডেমোতে রসিদে পেয়েছিল, CO ২০ ডিসেম্বর ২০২৬)। ভেতরে ডাকা হলে Laravel
         *   নিজে বাইরের লেনদেনে ছুড়ে দেয় — savepoint-এ ফেরা নয়। ⓘ নিয়ম, অঙ্ক বা সিল বদলায় না; MySQL আগের চেষ্টাটা পুরো ফিরিয়ে দেয়,
         *   তাই খাতায় একবারই। ⛔ আবার চেষ্টায় মডেলটা খাতা থেকে নতুন করে পড়া — আগের চেষ্টার forceFill স্মৃতিতে "পাকা" রেখে যায়, আর
         *   তখন save() কিছুই লিখত না (খাতায় সারি, কাগজ খসড়া)।
         */
        return DB::transaction(function () use ($voucher, $ownable, &$try) {
            if ($try++ > 0) {
                $voucher->refresh();
                $voucher->load('lines.account');
            }

            /*
             * ⛔ সারি তালা দিয়ে অবস্থা আবার পড়া — Accounts-Finance অডিট ম২, ৪ অক্টোবর ২০২৬।
             * ⚠️ উপরের পরখ হাতে ধরা মডেল দেখে। একই মুহূর্তে কেউ "বাতিল" চাপলে দুইজনেই "খসড়া" দেখতেন: বাতিল কিছু ফেরাত না
             * (খাতায় তখনো কিছু নেই), আর পোস্ট খাতায় বসাত — শেষে কাগজ "বাতিল", অথচ টাকা খাতায়। ⓘ এখন দ্বিতীয়জন অপেক্ষা
             * করেন, তারপর আসল অবস্থা দেখে থামেন ([[cancel()]]-এও একই তালা)।
             */
            $status = $this->lockedStatus($voucher);

            if ($status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => $status === DocumentStatus::CANCELLED
                        ? __('accounts::validation.cancelled_cannot_post')
                        : __('accounts::validation.already_posted', ['no' => $voucher->document_no]),
                ]);
            }

            /*
             * ⛔ লেনদেন নম্বর লেনদেনের ভেতরে — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️১৩; [[ATransactionNumberIsCheckedAcrossBranchesTest]])।
             * ⓘ যাচাইটা খাতা-জোড়া (`money_account_id`) মাথায় লিখেও দেয়। আগে লেনদেনের বাইরে ছিল: পরে টাকা না থাকায় পোস্ট থামলেও
             * খসড়ায় জোড়াটা রয়ে যেত, আর সঠিক ভাউচারে একই TrxID আর বসত না। এখন পোস্ট থামলে জোড়াও ফেরে।
             */
            $this->assertBankReferenceIsFree($voucher);

            // ⚠️ লেনদেনের ভিতরে, খাতায় তোলার আগে — তালা আর মাপা একই লেনদেনে
            $this->assertMoneyIsThere($voucher);
            $this->assertAgainstFits($voucher);
            // ⭐ বহু বিলের প্রতিটা সারি — একই পাঁচ প্রশ্ন, তালাসহ, আর যোগফল ≤ মোট ([[VoucherAllocations::assertFit()]])
            app(VoucherAllocations::class)->assertFit($voucher);

            $this->posting->post(
                Voucher::SOURCE_TYPES[$voucher->type],
                $voucher->id,
                $voucher->trx_date,
                $this->ledgerLines($voucher, $ownable),
                documentNo: $voucher->document_no,
                branchId: $voucher->branch_id,
            );

            $voucher->forceFill([
                'status' => DocumentStatus::CONFIRMED,
                'amount' => $voucher->totals()['debit'],
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ])->save();

            $this->settle($voucher, settled: true);
            $this->raiseTaxDuties($voucher);

            /*
             * ⓘ অন্য মডিউলকে জানানো — লেনদেন পাকা হওয়ার পরে, আগে নয়।
             * ⚠️ আগে জানালে শ্রোতা এমন ভাউচার দেখত যেটা একটু পরে
             * রোলব্যাক হয়ে যেতে পারে (অনুমোদনে আটকানো, মাসের তালা)।
             * [[VoucherPosted]]-এ কারণ লেখা।
             */
            DB::afterCommit(fn () => event(VoucherPosted::from($voucher)));

            return $voucher->fresh(['lines']);
        }, PostingEngine::DEADLOCK_ATTEMPTS);
    }

    /**
     * ⭐ পরিশোধ ভাউচারে কাটা কর আর ভ্যাটের করণীয় — কোষাগারে জমা (AIT, VDS আলাদা) আর VDS কাটলে সরবরাহকারীকে মূসক-৬.৬ (cb-ma-4, ২৫ অক্টোবর
     * ২০২৬; সরবরাহকারী-পরিশোধের হুবহু [[\App\Modules\Purchase\Services\PaymentService::raiseTaxDuties()]])।
     *
     * ⛔ আগে পরিশোধ ভাউচারে AIT/VDS কাটলে খাতায় ২১২১/২১২২ বসত, অথচ কোনো করণীয় উঠত না — জমার শেষ দিন কেউ মনে করাত না, আর নকশার কমলা
     * লাইন ("দুটোই করণীয় তালিকায় উঠবে") ভাউচারে মিথ্যা হত। ⓘ কেবল সত্যি কাটা হলে (শূন্যে দায় নেই); একই ভাউচারে আবার ডাকলে নতুন সারি
     * নয় ([[ComplianceObligations::raise()]] আগেরটাই ফেরায়); বাতিলে খোলা করণীয় ফেরে ([[cancel()]])।
     */
    private function raiseTaxDuties(Voucher $voucher): void
    {
        if ($voucher->type !== Voucher::PAYMENT) {
            return;
        }

        $duties = app(ComplianceObligations::class);
        $raise = fn (string $kind, string $subject, string $amount) => $duties->raise(
            (int) $voucher->company_id, $voucher->branch_id === null ? null : (int) $voucher->branch_id,
            Voucher::SOURCE_TYPES[Voucher::PAYMENT], (int) $voucher->id, (string) $voucher->document_no,
            $kind, $subject, $amount, $voucher->trx_date,
        );

        $ait = (string) ($voucher->ait_amount ?? '0');
        $vds = (string) ($voucher->vds_amount ?? '0');

        $raise(ComplianceObligation::KOSAGAR_DEPOSIT, ComplianceObligation::AIT, $ait);
        $raise(ComplianceObligation::KOSAGAR_DEPOSIT, ComplianceObligation::VDS, $vds);
        $raise(ComplianceObligation::MUSHAK_66_ISSUE, ComplianceObligation::VDS, $vds);
    }

    /**
     * ⭐ "কোন কাগজের বিপরীতে" — কাগজটা নিজেই বলে কোন ভাউচার তাকে মেটাতে পারে (গ২, Accounts-Finance অডিট,
     * ৪ অক্টোবর ২০২৬; [[SettlementTerms]])।
     *
     * ⛔ আগে ঘরটায় যা লেখা থাকত তা-ই মানা হত: ১ টাকার রসিদে ৫ লাখের মূলধন "এসেছে", সইয়ের অপেক্ষায় থাকা উত্তোলন
     * "পরিশোধিত", এক গ্রাহকের টাকায় আরেক গ্রাহকের বিল শোধ।
     *
     * ⓘ মাপা হয়:
     *  · কাগজটা আছে, এই কোম্পানিতে।
     *  · এখনো খোলা।
     *  · ভাউচারের ধরন মেলে।
     *  · অঙ্ক হুবহু, বা বিলের বেলায় বাকির বেশি নয়।
     *  · পক্ষ মেলে।
     *
     * ⓘ অঙ্ক = আসল টাকা: পরিশোধে ব্যাংক চার্জ আলাদা ডেবিট সারিতে বসে ([[paidWithCharge()]]), তাই সেটা বাদ। রসিদে
     * চার্জ টাকার ভেতর থেকেই কাটে, তাই ডেবিটের মোটই অঙ্ক।
     *
     * ⓘ তালাসহ পড়া, লেনদেনের ভিতরে — একই বিলের দুই রসিদ একসাথে এলে দুইজনেই পুরো বাকি দেখত।
     *
     * ⓘ কাউন্টারের ভাউচার এখানে মাপা হয় না: কাগজ আর টাকা কাউন্টার একসাথেই লেখে, আর বিলের চেয়ে বেশি টাকা সেখানে
     * অগ্রিম হিসেবে ইচ্ছাকৃত। ঘরটা ফর্মে নেই, তাই হাতে পাঠিয়েও ঐ পথে ঢোকা যায় না ([[create()]]-এর `origin`)।
     *
     * ⓘ যে কাগজ কেবল সূত্র — কিছু মেটায় না (ঋণ সুবিধা, ভাড়ার চুক্তি) — তার কেবল থাকা মাপা হয়। ⛔ আর যে কাগজ মেটে
     * ([[SettledByAVoucher]]) অথচ শর্ত বলে না, তার বিপরীতে লেখাই যায় না — নীরবে মেনে নিলে ফাঁকটা ফিরত।
     */
    /** কাগজের শাখা চলতি মানুষের নাগালে, নয়তো তিনি এই ভাউচারের সইকারী; মানুষ না থাকলে সত্য */
    private function againstInReach(Model $document, Voucher $voucher): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return true;
        }

        $branch = $document->getAttribute('branch_id');

        return app(DataScope::class)->allows($user, UserDataScope::BRANCH, $branch === null ? null : (int) $branch)
            || ($voucher->exists && \App\Core\Engines\Approval\PaperSigners::isSigner($user, $voucher));
    }

    private function assertAgainstFits(Voucher $voucher): void
    {
        $type = (string) ($voucher->against_type ?? '');
        $id = (int) ($voucher->against_id ?? 0);

        if (($type === '' && $id <= 0) || $voucher->origin === Voucher::ORIGIN_COUNTER) {
            return;
        }

        $class = app(DrillResolver::class)->map()[$type] ?? null;
        $model = $class === null ? null : new $class;
        // ⓘ কাগজ কোম্পানির দেয়ালে, শাখার দেয়ালে নয় — শর্ত কাগজ নিজেই বলে; হেডারে অন্য শাখা থাকলে মাথার শাখার মুনাফা-ঘোষণা,
        //   পলিসির শাখার দাবি, চুক্তির নিজের ভাউচার "পাওয়া যায়নি" হত (২২ ডিসেম্বরের দেয়ালের পরে, i24A)
        $document = $model instanceof Model && $id > 0 ? $model->newQuery()->withoutGlobalScope('user-branch')->lockForUpdate()->find($id) : null;

        /*
         * ⛔ কোম্পানিতে খোঁজা, বিচার নাগালে (CO, ২৪ ডিসেম্বর ২০২৬) — এক শাখায় আটকানো কর্মী অন্য শাখার কাগজের আইডি হাতে বসিয়ে তার
         *   বিপরীতে ভাউচার লিখতে পারেন না; উত্তর "পাওয়া যায়নি", আছে কি নেই তাও বলা হয় না। ⓘ মালিক ও সব-শাখার মানুষের নাগাল সব শাখা।
         *   ⓘ শেষ সইয়ে ভাউচার পাকা করেন এই ভাউচারের সইকারী — নাগালের বাইরে হলেও ([[\App\Core\Concerns\OpensInReach::opensFor()]]-এর
         *   একই ছাড়)। কর্মী না থাকলে (কনসোল, সারির কাজ) শাখার প্রশ্ন নেই, দেয়ালের মতোই।
         */
        if ($document !== null && ! $this->againstInReach($document, $voucher)) {
            $document = null;
        }

        if ($document === null) {
            throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_unknown')]);
        }

        /*
         * ⛔ বন্ধ কাগজ আর ভাউচার নেয় না — অর্থের নিরীক্ষা (fe, ১৪ অক্টোবর ২০২৬; [[AClosedFacilityTakesNoVoucherTest]])। ⓘ বন্ধ ব্যাংক
         * সুবিধার বিপরীতে Accounts-এর ভাউচারে টাকা তোলা যেত; সুবিধার খাত সব ঋণের ভাগের, তাই খাত নয় — কাগজটাকেই প্রশ্ন ([[AcceptsVouchers]])।
         */
        if ($document instanceof \App\Core\Contracts\AcceptsVouchers && ! $document->acceptsVouchers()) {
            throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_closed')]);
        }

        if (! $document instanceof SettlementTerms) {
            if ($document instanceof SettledByAVoucher) {
                throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_unknown')]);
            }

            return;
        }

        $terms = $document->settlementTerms();

        if (! $terms['open']) {
            throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_closed')]);
        }

        if ($terms['voucher_type'] !== $voucher->type) {
            throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_wrong_type')]);
        }

        $debit = $voucher->totals()['debit'];
        $paid = $voucher->type === Voucher::RECEIPT ? $debit : bcsub($debit, (string) ($voucher->charge_amount ?? '0'), 4);
        $cmp = bccomp($paid, (string) $terms['amount'], 4);

        if (($terms['up_to'] ?? false) ? $cmp > 0 : $cmp !== 0) {
            throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_wrong_amount', [
                'amount' => Money::format($paid),
                'expected' => Money::format((string) $terms['amount']),
            ])]);
        }

        /*
         * ⛔ সই-হওয়া কাগজের টাকা সই-হওয়া খাতেই — হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[AClaimIsPaidIntoItsSignedHeadTest]])।
         * ⓘ কর্মীর খরচের দাবির ভাউচার নিজের সই নেয় না (সই কাগজে, [[VoucherApproval::actionFor()]]); আগে খাত মেলানো হত না, তাই
         * খসড়ায় অগ্রিমের ডেবিট খরচের খাতে (বেতন থেকে আর কাটা যেত না) বা খরচ অন্য খাতে বসিয়ে পাকা করা যেত — সই ছাড়াই।
         */
        if (isset($terms['debit_accounts'])) {
            $allowed = array_map('intval', (array) $terms['debit_accounts']);
            $landing = $voucher->lines
                ->filter(fn (VoucherLine $line) => in_array((int) $line->account_id, $allowed, true))
                ->reduce(fn (string $sum, VoucherLine $line) => bcadd($sum, (string) $line->debit, 4), '0');

            if (bccomp($landing, $paid, 4) !== 0) {
                throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_wrong_account')]);
            }
        }

        $partyType = $terms['party_type'] ?? null;

        if ($partyType === null) {
            return;
        }

        $hasParty = $voucher->party_type !== null && $voucher->party_id !== null;

        if ($hasParty
            ? ($voucher->party_type !== $partyType || (int) $voucher->party_id !== (int) ($terms['party_id'] ?? 0))
            : ($terms['party_required'] ?? false)) {
            throw ValidationException::withMessages(['against_id' => __('accounts::validation.against_wrong_party')]);
        }
    }

    /**
     * ⛔ ব্যাংকে মেলানো ভাউচার বাতিল নয় — ম৩। ⓘ [[AccountsReversalService]]-এর একই নিয়ম, একই বার্তা; এখানে বসায় প্রতিটা বাতিলের
     * পথ ঢাকা পড়ে (ভাউচারের পর্দা, উল্টো কাগজ, আন্তঃকোম্পানি, অন্য মডিউল)।
     */
    private function assertNotReconciled(Voucher $voucher): void
    {
        $lineIds = $voucher->lines->pluck('id');

        if ($voucher->lines->whereNotNull('reconciliation_id')->isNotEmpty()
            || BankStatementMatch::holdsAnyOf($lineIds)) {
            throw ValidationException::withMessages([
                'cancel_reason' => __('accounts::reversal.reconciled', ['no' => $voucher->document_no]),
            ]);
        }
    }

    /**
     * ভাউচারের অবস্থা, সারি তালা দিয়ে — ম২। ⓘ হাতে থাকা মডেল ধরেই খোঁজা, তাই কোম্পানির স্কোপ লাগে না (আন্তঃকোম্পানির
     * দুই পাশ অন্য কোম্পানির প্রসঙ্গেও এখান দিয়ে যায়)।
     */
    private function lockedStatus(Voucher $voucher): string
    {
        return (string) Voucher::query()->withoutGlobalScopes()
            ->whereKey($voucher->getKey())
            ->lockForUpdate()
            ->value('status');
    }

    /** দুই পাশ একসাথে উল্টানোর ভিতরে আছি কি না — [[cancellingBothSides()]] */
    private static int $bothSides = 0;

    /**
     * ⭐ আন্তঃকোম্পানির দুই পাশ একসাথে — কেবল [[InterCompanyService::reverse()]] এর ভিতর দিয়ে (গ১২, ৪ অক্টোবর ২০২৬)।
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public static function cancellingBothSides(\Closure $work): mixed
    {
        self::$bothSides++;

        try {
            return $work();
        } finally {
            self::$bothSides--;
        }
    }

    /**
     * ⛔ আন্তঃকোম্পানি লেনদেনের এক পাশ একা বাতিল বা উল্টো নয় — গ১২, Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬।
     *
     * ⓘ আগে ভাউচারের পর্দা থেকে এক পাশ (দেওয়ার বা পাওয়ার) একা বাতিল করা যেত: অন্য কোম্পানিতে টাকা পাওয়া থেকেই যেত,
     * আর দুই কোম্পানির চলতি হিসাব শূন্যে মিলত না। ⓘ দুই পাশ একসাথে উল্টায় [[InterCompanyService::reverse()]];
     * উল্টো কাগজের পথও ([[AccountsReversalService::reverseVoucher()]]) এখান দিয়েই যায়, তাই সেটাও থামে।
     *
     * ⓘ সারিটা অন্য কোম্পানির হতে পারে (পাওয়ার পাশ), তাই কোম্পানির ছাঁকনি তুলে খোঁজা — আর মেলানো হয় ভাউচারটা ঐ
     * পাশের কোম্পানিরই কি না।
     */
    /**
     * ⛔ অন্য কাগজের সইয়ে বাঁধা খসড়া ভাউচার ভাউচারের পাতা থেকে বদলায় না, পাকাও হয় না — হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬
     * ([[AVoucherSignedForAnotherPaperStaysAsSignedTest]])।
     *
     * ⓘ অর্থের কাগজ (হাতে ঋণ, আমানত, ভাড়া, বীমা, মুনাফা…) নিজের সই নেয় ভাউচারের উপরেই, `finance` ছকে ([[FinanceSignature]]);
     * আন্তঃকোম্পানির দুই পাশের সই নেয় লেনদেনের কাগজ ([[InterCompanyService]])। ⛔ আগে সাধারণ ভাউচারের পাতা কেবল খসড়া
     * কি না দেখত: সইয়ের অপেক্ষায় বা সইয়ের পরে খাত-অঙ্ক বদলে দেওয়া যেত (শেষ সই পোস্ট করত বদলানোটা), বা সেখান থেকেই
     * পাকা করে কাগজের নিজের সইটাই এড়ানো যেত। ⓘ নিজের (`accounts`) ছকের সই এখানে বাধা নয় — সেটা এই পাতারই সই।
     */
    public function assertNotSignedElsewhere(Voucher $voucher, bool $posting = false): void
    {
        /*
         * ⓘ বদলানো — অপেক্ষায় বা সইয়ের পরে, কোনোটাতেই নয়। পাকা করা — অপেক্ষায় নয় (সই এড়ানো); সইয়ের পরে কেবল যদি
         * সইটা এখনো ঠিক এই ভাউচারকে ঢাকে ([[DocumentFingerprint::forApproval()]]) — শেষ সইয়ের নিজে-পোস্ট আটকে গেলে
         * (মাস বন্ধ…) সই-হওয়া জিনিসটাই হাতে পাকা করার পথ খোলা থাকে।
         */
        $signedElsewhere = $voucher->isDraft() && Approval::query()
            ->where('approvable_type', $voucher::class)
            ->where('approvable_id', $voucher->id)
            ->where('module', '<>', VoucherApproval::MODULE)
            // ⓘ এই ভাউচারের নিজের কম-বেশির মালিকের সই অন্য কাগজের নয় — সেটা নিজের পথেই পোস্ট পর্যন্ত যায় ([[VoucherApproval::differenceStopping()]]; cb-ma-5)
            ->where(fn ($q) => $q->where('module', '<>', \App\Modules\Accounts\Support\DifferenceSignature::MODULE)->orWhere('action', '<>', \App\Modules\Accounts\Support\DifferenceSignature::ACTION))
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->get()
            ->contains(fn (Approval $a) => ! $posting
                || $a->status === Approval::PENDING
                || ($a->state_hash !== null && ! hash_equals((string) $a->state_hash,
                    app(\App\Core\Engines\Approval\DocumentFingerprint::class)->forApproval($a, $voucher))));

        $interCompany = $voucher->isDraft() && InterCompanyTransfer::query()->withoutGlobalScopes()
            ->where(fn ($q) => $q->where('out_voucher_id', $voucher->id)->orWhere('in_voucher_id', $voucher->id))
            ->get()
            ->contains(fn (InterCompanyTransfer $t) => ((int) $t->out_voucher_id === (int) $voucher->id && (int) $t->company_id === (int) $voucher->company_id)
                || ((int) $t->in_voucher_id === (int) $voucher->id && (int) $t->counter_company_id === (int) $voucher->company_id));

        if ($signedElsewhere || $interCompany) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.signed_elsewhere', ['no' => $voucher->document_no]),
            ]);
        }
    }

    private function assertNotOneSideOfInterCompany(Voucher $voucher): void
    {
        if (self::$bothSides > 0) {
            return;
        }

        $transfer = InterCompanyTransfer::query()->withoutGlobalScopes()
            ->where(fn ($q) => $q->where('out_voucher_id', $voucher->id)->orWhere('in_voucher_id', $voucher->id))
            ->get()
            ->first(fn (InterCompanyTransfer $t) => ((int) $t->out_voucher_id === (int) $voucher->id && (int) $t->company_id === (int) $voucher->company_id)
                || ((int) $t->in_voucher_id === (int) $voucher->id && (int) $t->counter_company_id === (int) $voucher->company_id));

        if ($transfer !== null) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.inter_company_one_side', ['no' => $voucher->document_no]),
            ]);
        }
    }

    /**
     * যে নথির বিপরীতে এই ভাউচার, সেটাকে নিষ্পন্ন বা আবার খসড়া করা।
     *
     * ── ⭐ মালিকের স্থাপত্যগত সিদ্ধান্ত, ১৪ সেপ্টেম্বর ২০২৬ ───────────
     * *"অর্থে মূলধন লিখে হিসাবে রিসিভ করলেই তো সমাধান।"* অর্থ কেবল লেখে
     * "কে কত দেবেন"; টাকা গ্রহণ করে একাই রসিদের পর্দা। ⛔ কিন্তু ভাগটা
     * তখনই কাজ করে যখন রসিদ পোস্ট হলে অর্থের সারিটাও নিষ্পন্ন হয় —
     * নাহলে সারিটা চিরকাল খসড়া, আর এক সত্যের দুইটা উৎস।
     *
     * ── ⚠️ কেন ক্লাসটার নাম এখানে লেখা নেই ──────────────────────────
     * Accounts-এর `depends_on` ফাঁকা — বাকি সবাই তার উপর দাঁড়ায়। এখানে
     * `CapitalEntry` লিখলে চক্রাকার নির্ভরতা, আর [[BoundariesTest]]
     * ঠিকই ধরত।
     *
     * ⭐ তাই ধরনটা থেকে ক্লাসে পৌঁছানো হয় [[DrillResolver]] দিয়ে, ঠিক
     * যেভাবে খতিয়ানের সারি তার উৎস-নথি খুঁজে পায়। এই সেবা কেবল
     * [[SettledByAVoucher]] চুক্তিটা চেনে।
     *
     * ── ⓘ তিনটা নীরব পথ, আর তিনটাই ইচ্ছাকৃত ────────────────────────
     * ধরন নেই · ধরনটা কোনো মডিউল ঘোষণা করেনি · ক্লাসটা চুক্তিটা প্রয়োগ
     * করে না — তিন ক্ষেত্রেই কিছুই হয় না, ভাউচারটা স্বাভাবিকভাবে বসে।
     *
     * ⚠️ এটা ঝুঁকি বহন করে: ঘোষণা ভুলে গেলে হুকটা নীরবে কিছুই করবে না।
     * কিন্তু বিকল্পটা আরও খারাপ — হাতে খোলা একটা সাধারণ রসিদে `against_*`
     * খালি থাকে, আর সেখানে ছুঁড়লে রোজকার কাজই বন্ধ হত। তাই শর্তটা
     * চুক্তির ডকেই লেখা, যেখানে যিনি প্রয়োগ করবেন তিনি পড়বেন।
     */
    private function settle(Voucher $voucher, bool $settled): void
    {
        $type = (string) ($voucher->against_type ?? '');
        $id = (int) ($voucher->against_id ?? 0);

        if ($type === '' || $id <= 0) {
            return;
        }

        $class = app(DrillResolver::class)->map()[$type] ?? null;

        if ($class === null) {
            return;
        }

        /*
         * ⚠️ ক্লাসটাকে **দুইটাই** হতে হবে — একটা Eloquent মডেল আর
         * চুক্তিটার প্রয়োগকারী।
         *
         * ⓘ কেবল `is_subclass_of(..., SettledByAVoucher::class)` দেখে
         * `$class::query()` ডাকা যায় না: চুক্তিতে `query()` নেই, তাই
         * ওটা একটা সত্যিকারের ধরন-ভুল ছিল আর স্ট্যাটিক বিশ্লেষণ ঠিকই
         * ধরেছে। সারাইটা টীকা নয় — একটা **সত্যিকারের নমুনা** বানিয়ে
         * দুইটা শর্তই যাচাই করা, ঠিক যেভাবে
         * [[App\Core\Services\PartyRegistry::modelFor()]] করে।
         */
        $model = new $class;

        if (! $model instanceof Model || ! $model instanceof SettledByAVoucher) {
            return;
        }

        $document = $model->newQuery()->find($id);

        if (! $document instanceof SettledByAVoucher) {
            return;
        }

        $settled
            ? $document->settleWith((int) $voucher->id)
            : $document->unsettle((int) $voucher->id);
    }

    /**
     * ⭐ পোস্ট হওয়া ভাউচারের সংশোধন — মালিক, ৩ অক্টোবর ২০২৬।
     *
     * *"মাস ক্লোজ না হওয়া পর্যন্ত সুপার অ্যাডমিন সব পোস্টেড কাগজ এডিট করতে পারবেন।"*
     *
     * ⓘ পাহারা, তালা, এক লেনদেন, আগে-পরের ছবি — সব [[RevisionKeeper::edit()]]-এর। এখানে কেবল
     * ভাউচারের নিজের অংশ: মাথা আর সারি লেখা। নম্বর আর ধরন বদলায় না ([[writeHeaderAndLines()]]),
     * অবস্থাও না — পোস্ট হওয়া ভাউচার পোস্ট হয়েই থাকে।
     *
     * @param  array<string, mixed>  $data  খসড়ার সম্পাদনার একই যাচাই করা ঘর
     * @param  list<array<string, mixed>>  $lines
     */
    public function editPosted(
        Voucher $voucher,
        User $user,
        string $reason,
        array $data,
        array $lines,
        // ⓘ খরচের চালান-ভাগ — সংশোধনের একই লেনদেনে, নইলে ভাগ পুরনো অঙ্কে থাকত ([[replaceBillShares()]])
        ?array $billShares = null,
        string $basis = 'qty',
    ): DocumentRevision {
        // ⛔ যে ভাউচার অন্য কাগজের সাথে বাঁধা, তা এখান দিয়ে নয় — কারণসহ থামে (পাকা ভাউচার সম্পাদনা, মালিক ৫ অক্টোবর ২০২৬)
        $why = $this->whyNotRevisable($voucher);

        if ($why !== null) {
            throw ValidationException::withMessages(['edit' => $why]);
        }

        $this->assertNoChequeReceived($voucher->type,
            array_key_exists('instrument', $data) ? $data['instrument'] : $voucher->instrument);

        return app(RevisionKeeper::class)->edit($voucher, $user, $reason, function (Voucher $locked) use ($data, $lines, $billShares, $basis): void {
            $this->writeHeaderAndLines($locked, [...$data, 'status' => $locked->status], $lines);

            if ($billShares !== null) {
                $this->replaceBillShares($locked, $billShares, $basis);
            }
        });
    }

    /**
     * ⭐ পাকা ভাউচার কেন এখান দিয়ে সম্পাদনা করা নিরাপদ নয় — `null` মানে নিরাপদ (মালিকের আদেশ, ৫ অক্টোবর ২০২৬)।
     *
     * ⓘ সুইচ, সুপার অ্যাডমিন আর খোলা মাস দেখে [[PostedEdit]]; এটা দেখে ভাউচারটা অন্য কিছুর সাথে বাঁধা কি না। বাঁধা থাকলে
     * এখানে অঙ্ক বদলালে অন্য পাশটা পুরনো অঙ্কে থেকে যেত — তাই পর্দা বোতামের জায়গায় এই কারণটাই দেখায়, চুপচাপ লুকায় না।
     *  · কাউন্টারের বিল থেকে আসা রসিদ/পরিশোধ — বিলটা সম্পাদনা করতে হয়
     *  · অন্য কাগজ নিষ্পন্ন করে (`against`) — সেই কাগজের অঙ্ক আর অবস্থা এই টাকার উপর দাঁড়িয়ে
     *  · আন্তঃকোম্পানির এক পাশ — দুই পাশ একসাথে না বদলালে দুই কোম্পানি আর মেলে না
     *  · ব্যাংকে মেলানো — মেলানোটা পুরনো অঙ্কে দাঁড়িয়ে
     */
    /**
     * ⛔ যে কাগজ নিজের খসড়া ভাউচার এই পর্দায় (বা ভাউচারের শেষ সইয়ে, [[VoucherWriter::post()]]) পাকা হতে পাঠায় — তার নিজের পাকা
     * করার পথ নেই, তাই [[ownerOf()]] এদের ধরে না; ধরলে কাজটা চিরকাল আটকে থাকত (fe, ১৪ অক্টোবর ২০২৬;
     * [[ADraftHandedToTheVoucherScreenIsPostedThereTest]])। অর্থের (`fin_*`) কাগজ নিজের সইয়ে নিজে পাকা করে, তাই পাহারায় থাকে।
     *
     * ⓘ কর্মীর খরচের দাবি/অগ্রিম — শেষ সইয়ে খসড়া, ক্যাশিয়ার নিজের টিল থেকে ভাউচারের পর্দায় পাকা করেন।
     * ⓘ চালান আর ট্রিপের ভাড়া — হাতে লেখা ভাউচারের পথে; সই লাগলে শেষ সইয়ে, লেখক নিজে হলে অন্য কেউ ভাউচারের পর্দা থেকে।
     * ⓘ জমার খবরের রসিদ — একই পথ (মালিক, ২০ নভেম্বর ২০২৬: খবরের টাকা রসিদে): সই লাগলে শেষ সইয়ে, লেখক নিজে হলে অন্য কেউ এই পর্দা
     *   থেকে, বা খবরের "অনুমোদন দিন" আবার চাপলে; না থাকলে অপেক্ষার রসিদ চিরকাল খসড়া থাকত।
     * ⓘ আটকে থাকা মজুরি — খসড়াটা HR বানায়, পাকা করেন হিসাবরক্ষক কোম্পানির অনুমোদনের নিয়মে; না থাকলে টাকা দেওয়ার পথই বন্ধ (২৫ নভেম্বর ২০২৬)।
     */
    private const HANDED_TO_THE_VOUCHER_SCREEN = [
        'hr_expense_claims.payment_voucher_id',
        'sal_challans.fare_voucher_id',
        'sal_shipments.fare_voucher_id',
        'sal_deposit_claims.voucher_id',
        'hr_held_wage_payments.voucher_id',
        // ⓘ ব্র্যান্ডের ওয়ারেন্টি দাবির টাকার রসিদ — সার্ভিস খসড়া বানায়, হিসাবরক্ষক ভাউচারের পর্দায় পাকা করেন (সার্ভিসের ফাঁক ২০১)
        'svc_job_cards.claim_voucher_id',
        // ⓘ বাইরের মেরামতকারীর খরচ আর টেকনিশিয়ানের কমিশন — সার্ভিস খসড়া বানায়, হিসাবরক্ষক পাকা করেন (সার্ভিসের ফাঁক ২০৭, ২০৮)
        'svc_job_sublets.voucher_id',
        'svc_commission_payouts.voucher_id',
    ];

    /**
     * ⛔ এই ভাউচার অন্য কোনো কাগজের কি না — আর হলে কোন মডিউলের (অর্থের নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[AnotherPapersVoucherIsNotTouchedHereTest]])।
     *
     * ⓘ জমা, ঋণ, ভাড়া, মূলধন, বীমা, খরচের দাবি, গাড়িভাড়া — প্রত্যেকে নিজের ভাউচার বানিয়ে নিজের সারিতে `…voucher_id` রাখে। Accounts-এর
     * পর্দা থেকে সেই ভাউচার বদলালে বা আলাদা পাকা করলে মূল কাগজ জানত না, আর তার সই এড়ানো যেত। ⓘ Accounts কোনো মডিউলের নাম জানে না
     * (নির্ভরতা নেই), তাই উত্তর ডাটাবেসের নিজের তালিকা থেকে: যে টেবিলে `…voucher_id` ঘর আছে (ভাউচারের নিজের সন্তান বাদ), সেখানে এই
     * ভাউচারের সারি থাকলেই সে অন্য কাগজের। মডিউলের নাম টেবিলের আগাম অংশ থেকে, না চিনলে "অন্য মডিউল"।
     */
    /**
     * ⛔ অন্য কাগজের ভাউচার হাতে নয় — পাকা করার দরজা ([[VoucherWriter::post()]]) সইয়ের অনুরোধের **আগেই** এটা দেখে (Api/Sync নিরীক্ষা,
     * ১৪ অক্টোবর ২০২৬; fe-র প্রশ্ন; [[AnotherPapersVoucherAskedForASignatureFirstTest]])। ⚠️ আগে সই চালু থাকলে ওয়েব বা ফোন থেকে হাতে
     * "পাকা" চাপলে আগে সইয়ের অনুরোধ বসত — সইকারী সই দিতেন, তারপর শেষ সইয়ে পাকা করতে গিয়ে তবে "নিজের মডিউলে" বলে থামত।
     */
    public function refuseIfOwnedElsewhere(Voucher $voucher): void
    {
        if (($owner = $this->ownerOf($voucher)) !== null) {
            throw ValidationException::withMessages(['status' => __('accounts::revision.owned_elsewhere', ['no' => $voucher->document_no, 'module' => $owner])]);
        }
    }

    private function ownerOf(Voucher $voucher): ?string
    {
        /*
         * ⓘ টেবিলের তালিকা একবার, ক্যাশে — শেষ মাইগ্রেশনের নাম চাবিতে, তাই নতুন মাইগ্রেশন এলে নিজে থেকে নতুন তালিকা (fe, ১৪ অক্টোবর ২০২৬)।
         * ⓘ খোঁজা চলে কেবল হাতের পাকা/সম্পাদনা আর সংশোধনের প্রশ্নে, ইঞ্জিনের প্রতিটা দাখিলায় নয়। ⓘ কাঠামো পড়া হয় Laravel-এর Schema দিয়ে (চলতি ডাটাবেস, MariaDB/MySQL দুটোতেই),
         * কাঁচা SQL নয়; টেবিলের নাম ছোট হাতে, আর কেবল `company_id`-ওয়ালা টেবিল — খোঁজা সবসময় কোম্পানি ধরে।
         */
        $version = (string) DB::table('migrations')->max('migration');
        $columns = \Illuminate\Support\Facades\Cache::rememberForever('accounts.voucher_owners.'.md5($version), function (): array {
            $found = [];

            foreach (\Illuminate\Support\Facades\Schema::getTables() as $table) {
                $name = strtolower((string) $table['name']);

                // ⓘ ভাউচারের নিজের সন্তান — অন্য কাগজ নয়; `acc_voucher_expense_lines` খরচের লাইন, `company_id` আছে বলে না বাদ দিলে নিজের
                //   খরচের ভাউচারকেই "অন্য মডিউলের কাগজ" ধরত আর জমা থামত (fe, ৩১ অক্টোবর ২০২৬, main মেশানোর পরে Mac-এ ধরা)
                if (in_array($name, ['voucher_lines', 'acc_voucher_bill_shares', 'acc_inter_company', 'acc_voucher_expense_lines'], true)) {
                    continue;
                }

                $listing = \Illuminate\Support\Facades\Schema::getColumnListing($name);

                if (! in_array('company_id', $listing, true)) {
                    continue;
                }

                foreach ($listing as $column) {
                    if (str_ends_with((string) $column, 'voucher_id')) {
                        $found[] = ['t' => $name, 'c' => (string) $column];
                    }
                }
            }

            return $found;
        });

        foreach ($columns as $row) {
            $table = $row['t'];

            // ⓘ নিজের খসড়া ভাউচারের পর্দায় পাকা হতে পাঠানো কাগজ — পাহারা খাটে না ([[HANDED_TO_THE_VOUCHER_SCREEN]])
            if (in_array($table.'.'.$row['c'], self::HANDED_TO_THE_VOUCHER_SCREEN, true)) {
                continue;
            }

            $held = DB::table($table)
                ->where('company_id', $voucher->company_id)
                ->where($row['c'], $voucher->getKey())
                ->exists();

            if ($held) {
                $prefix = strtok($table, '_');
                $key = 'accounts::revision.module_'.$prefix;

                return __($key) !== $key ? __($key) : __('accounts::revision.module_other');
            }
        }

        return null;
    }

    public function whyNotRevisable(Voucher $voucher): ?string
    {
        if ($voucher->origin === Voucher::ORIGIN_COUNTER) {
            return __('accounts::revision.from_counter', ['no' => $voucher->document_no]);
        }

        if (($owner = $this->ownerOf($voucher)) !== null) {
            return __('accounts::revision.owned_elsewhere', ['no' => $voucher->document_no, 'module' => $owner]);
        }

        if (filled($voucher->against_type) && (int) $voucher->against_id > 0) {
            return __('accounts::revision.settles_a_paper', ['no' => $voucher->document_no, 'paper' => $this->againstLabel($voucher)]);
        }

        $interCompany = InterCompanyTransfer::query()->withoutGlobalScopes()
            ->where(fn ($q) => $q->where('out_voucher_id', $voucher->id)->orWhere('in_voucher_id', $voucher->id))
            ->exists();

        if ($interCompany) {
            return __('accounts::revision.inter_company_side', ['no' => $voucher->document_no]);
        }

        $voucher->loadMissing('lines');

        if ($voucher->lines->whereNotNull('reconciliation_id')->isNotEmpty()
            || BankStatementMatch::holdsAnyOf($voucher->lines->pluck('id'))) {
            return __('accounts::revision.reconciled', ['no' => $voucher->document_no]);
        }

        return null;
    }

    /** বাঁধা কাগজের নম্বর — না পাওয়া গেলে ধরনের নাম */
    private function againstLabel(Voucher $voucher): string
    {
        $class = app(DrillResolver::class)->map()[(string) $voucher->against_type] ?? null;
        $document = $class !== null ? (new $class)->newQuery()->find((int) $voucher->against_id) : null;

        return $document !== null && method_exists($document, 'drillDocumentNo')
            ? (string) $document->drillDocumentNo()
            : (string) $voucher->against_type;
    }

    /**
     * সংশোধনের পরে আবার খাতায় — [[post()]]-এর একই যাচাই, একই সারি; অবস্থা, সই আর ঘটনা নয়।
     *
     * ⚠️ অবস্থা আগে থেকেই "পোস্ট হয়েছে", আর অনুমোদনকারী যিনি ছিলেন তিনিই থাকেন — সংশোধনকারীর নাম
     * সংশোধনের সারিতে ([[DocumentRevision]])। ⓘ `VoucherPosted` আবার ছোড়া হয় না: শ্রোতারা (মূলধনের
     * খাতা) একই রসিদ দুইবার পেলে দুইবার লিখত।
     */
    public function repostAfterRevision(Voucher $voucher): void
    {
        $voucher->load('lines.account');

        $this->assertNoChequeReceived($voucher->type, $voucher->instrument);
        $this->assertLinesArePostable($voucher);
        $this->assertNoChequeInHandByHand($voucher);
        $this->assertCashLandsInOwnTill($voucher);
        $this->assertTheWayMatchesTheAccount($voucher);
        $this->assertPayeeBankIsSigned($voucher);
        // ⛔ ছাড় বা ৳০.৫০-এর বেশি রাউন্ডিং — মালিকের সই ঠিক এই কাগজে না থাকলে খাতায় নয় ([[VoucherApproval::assertDifferenceSigned()]]; cb-ma-5)
        app(VoucherApproval::class)->assertDifferenceSigned($voucher);
        $this->assertBankReferenceIsFree($voucher);
        $this->assertMoneyIsThere($voucher);
        // ⛔ সংশোধনে অন্য শাখার পক্ষ বসালেও থামে ([[assertPartyInItsBranch()]])
        $this->assertPartyInItsBranch($voucher, $this->accountsThatHoldAParty());

        $this->posting->post(
            Voucher::SOURCE_TYPES[$voucher->type],
            $voucher->id,
            $voucher->trx_date,
            $this->ledgerLines($voucher, $this->accountsThatHoldAParty()),
            documentNo: $voucher->document_no,
            branchId: $voucher->branch_id,
        );

        $voucher->forceFill(['amount' => $voucher->totals()['debit']])->save();
    }

    /**
     * মাথা আর সারি লেখা — খসড়ার সম্পাদনা আর পোস্ট হওয়া ভাউচারের সংশোধন, দুই পথের একই অংশ।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function writeHeaderAndLines(Voucher $voucher, array $data, array $lines): Voucher
    {
        $trxDate = Carbon::parse($data['trx_date'] ?? $voucher->trx_date);

        /*
         * ⛔ কাটা কর আর কম-বেশির ঘর ফাঁকা এলে শূন্য — [[create()]]-এর একই নিয়ম (`?? 0`)। আগে সম্পাদনায় ফর্মের ফাঁকা ঘর `null` হয়ে
         * NOT NULL কলামে যেত: লাইভে RCV-0441-এর লেনদেন নম্বর ঠিক করতে গিয়ে মালিক আর হিসাবরক্ষক তিনবার ৫০০ পেলেন
         * ("Column 'ait_amount' cannot be null", ১০ নভেম্বর ২০২৬, ১৭:১১)।
         */
        foreach (['ait_amount', 'vds_amount', 'difference_amount'] as $money) {
            if (array_key_exists($money, $data) && ($data[$money] === null || $data[$money] === '')) {
                $data[$money] = '0';
            }
        }

        $voucher->update([
            // ⛔ কেবল মাথার ঘর — জাবেদার পর্দা `lines` পাঠায়, আর তা মাথায় ঢালতে গেলে খসড়া সম্পাদনা ৫০০ দিত (৭ অক্টোবর ২০২৬;
            // সংশোধনের পথ একই ছাঁকনি নেয়, [[VoucherController::saveRevision()]])
            ...array_intersect_key($data, array_flip($voucher->getFillable())),
            // ⓘ সমন্বয়ের দাগ কেবল জাবেদায় — সম্পাদনাতেও ([[create()]]-এর একই শর্ত)
            ...(array_key_exists('is_adjusting', $data)
                ? ['is_adjusting' => $voucher->type === Voucher::JOURNAL && (bool) $data['is_adjusting']]
                : []),
            // ধরন ও নম্বর কখনো বদলায় না: নম্বরটা সিরিজ থেকে এসেছে আর
            // ধরন বদলালে ওই সিরিজটাই ভুল হয়ে যেত
            'type' => $voucher->type,
            'document_no' => $voucher->document_no,
            'trx_date' => $trxDate->toDateString(),
            'financial_year_id' => $this->resolveFinancialYear($trxDate)->id,
        ]);

        $this->replaceLines($voucher, $lines);
        $this->allocate($voucher, $data);

        return $voucher->fresh(['lines']);
    }

    /**
     * ⭐ এক টাকা, বহু বিল — `bills` এলে কোন বিলে কত, সারিতে লেখা ([[VoucherAllocations]]; cb-ma-4, ২৫ অক্টোবর ২০২৬)।
     *
     * ⓘ সারি পক্ষের নিজের খোলা বিল থেকে মেলানো হয়, ভুল হলে ঘর ধরে থামে (`bills.{i}.id`, `bills.{i}.amount`)। ⓘ বহু বিল থাকলে একক
     * "বিপরীতে" (অডিট ম১-এর পুরনো ঘর) খালি — একই বিল দুই পথে দুবার বসত। ⓘ `bills` না এলে কিছুই বদলায় না (পুরনো ফোন, অন্য মডিউল)।
     *
     * @param  array<string, mixed>  $data
     */
    private function allocate(Voucher $voucher, array $data): void
    {
        if (! array_key_exists('bills', $data)) {
            return;
        }

        $allocations = app(VoucherAllocations::class);
        $result = $allocations->resolve($voucher->party_type, $voucher->party_id === null ? null : (int) $voucher->party_id, (array) ($data['bills'] ?? []));

        if ($result['errors'] !== []) {
            throw ValidationException::withMessages($result['errors']);
        }

        $allocations->write($voucher, $result['rows']);

        if ($result['rows'] !== [] && filled($voucher->against_type)) {
            $voucher->forceFill(['against_type' => null, 'against_id' => null])->save();
        }
    }

    /**
     * খাতার সারিগুলো — পোস্ট আর সংশোধনের পরে আবার বসানো, দুই পথের একটাই সংজ্ঞা (৩ অক্টোবর ২০২৬)।
     *
     * ⛔ দুই জায়গায় লিখলে হেডারের পক্ষ কোন সারিতে নামে সেই নিয়মটা ([[post()]]-এর মন্তব্য) একদিন এক
     * পথে বদলাত আর অন্যটায় না — আর সংশোধিত ভাউচারের খাতা আসলটার থেকে আলাদা বসত।
     *
     * @param  array<int, list<string>>  $ownable  যে খাতগুলো কারো নামে বসে, আর কোন ধরনের ([[accountsThatHoldAParty()]])
     * @return list<array<string, mixed>>
     */
    private function ledgerLines(Voucher $voucher, array $ownable): array
    {
        /*
         * ⓘ মাথার পক্ষ নামে কেবল সেই সারিতে, যার খাত ঐ ধরনের পক্ষ নেয় — খাতের ধর্ম ([[Account::takesParty()]])। ⛔ নাহলে গ্রাহক
         * মাথায় থাকা রসিদের মূলধন-সারিতে (৩১০০ কেবল মানুষ নেয়) গ্রাহক বসতে যেত, আর ইঞ্জিন পুরো পোস্ট আটকাত।
         */
        $lands = fn (VoucherLine $line): bool => $voucher->party_type !== null
            && in_array((string) $voucher->party_type, $ownable[(int) $line->account_id] ?? [], true);

        return $voucher->lines->map(fn (VoucherLine $line) => [
            'account_id' => $line->account_id,
            'debit' => $line->debit,
            'credit' => $line->credit,
            'party_type' => $line->party_type ?? ($lands($line) ? $voucher->party_type : null),
            'party_id' => $line->party_id ?? ($lands($line) ? $voucher->party_id : null),
            'cost_center_id' => $line->cost_center_id,
            'narration' => $line->narration ?? $voucher->narration,
            'source_line_id' => $line->id,
        ])->all();
    }

    /**
     * বাতিল করা — বিপরীত এন্ট্রি দিয়ে, মুছে নয় (নিয়ম ৫)।
     *
     * মূল এন্ট্রিগুলো লেজারে থেকে যায়, আর তার পাশে সমান-উল্টো এন্ট্রি বসে।
     * মুছে দিলে ছাপা কাগজের নম্বরটা আর কোনো রেকর্ডের সাথে মিলত না, আর
     * অডিটে দেখা যেত একটা নম্বর ইস্যু হয়েছে কিন্তু কিছুই ঘটেনি।
     */
    /**
     * @param  string|null  $paperNo  উল্টো সারির কাগজ-নম্বর — উল্টো কাগজ (REV-…) হলে তারটা ([[AccountsReversalService]]); না দিলে ভাউচারেরটা
     */
    public function cancel(Voucher $voucher, string $reason, ?string $onDate = null, ?string $paperNo = null): Voucher
    {
        if ($voucher->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.already_cancelled'),
            ]);
        }

        $this->assertNotOneSideOfInterCompany($voucher);

        if (blank($reason)) {
            throw ValidationException::withMessages([
                'cancel_reason' => __('accounts::validation.cancel_reason_required'),
            ]);
        }

        $try = 0;

        // ⭐ উল্টো দাখিলাও শিকলের মাথা ধরে — deadlock-এ পুরো লেনদেন আবার, মডেল খাতা থেকে নতুন করে ([[post()]]-এর একই কারণ)
        return DB::transaction(function () use ($voucher, $reason, $onDate, $paperNo, &$try) {
            if ($try++ > 0) {
                $voucher->refresh();
            }
            /*
             * ⛔ সারি তালা দিয়ে আসল অবস্থা — ম২। ⚠️ হাতে ধরা মডেল "খসড়া" বললেও মাঝে কেউ পোস্ট করে থাকতে পারেন; তখন
             * খাতার দাখিলা না ফিরিয়েই কাগজ "বাতিল" হত। আর দুইজন একসাথে বাতিল চাপলে দাখিলা দুইবার উল্টাত।
             */
            $status = $this->lockedStatus($voucher);

            if ($status === DocumentStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => __('accounts::validation.already_cancelled'),
                ]);
            }

            $voucher->status = $status;

            // খসড়া কখনো লেজারে বসেনি, তাই ফেরানোরও কিছু নেই
            if ($voucher->isPosted()) {
                /*
                 * ⛔ Accounts-Finance অডিট ম৩, ৪ অক্টোবর ২০২৬ — দুইটা পাহারা, উল্টানোর আগে:
                 *  · ব্যাংকে মেলানো ভাউচার এখান দিয়ে বাতিল হয় না। ⚠️ আগে কেবল উল্টো কাগজের পথ ([[AccountsReversalService]])
                 *    এটা দেখত; ভাউচারের পর্দা, স্থানান্তর বা অন্য মডিউল সরাসরি এখানে এলে আগের মাসের মেলানো চুপচাপ ভুল হত।
                 *  · উল্টানোয় যে নগদ খাত থেকে টাকা বেরোয়, সেখানে টাকা থাকতে হবে। ⚠️ রসিদের টাকা খরচ হয়ে যাওয়ার পরে রসিদ
                 *    বাতিল করলে কাউন্টার ঋণাত্মক হত — পোস্টের সময় যে নিয়ম ([[assertMoneyIsThere()]]), বাতিলেও সেটাই।
                 */
                $voucher->load('lines.account');
                $this->assertNotReconciled($voucher);
                $this->assertMoneyIsThere($voucher, reversing: true, on: $onDate ?? now()->toDateString());

                $this->posting->reverse(
                    Voucher::SOURCE_TYPES[$voucher->type],
                    $voucher->id,
                    $onDate ?? now()->toDateString(),
                    $reason,
                    documentNo: $paperNo,
                );
            }

            $this->cancelItsAutoReversal($voucher, $reason, $onDate);

            // ⭐ কাটা কর ফিরল, তাই কোষাগারে জমা আর মূসক-৬.৬-এর খোলা করণীয়ও — সরবরাহকারী-পরিশোধের একই পথ ([[raiseTaxDuties()]])
            if ($voucher->type === Voucher::PAYMENT) {
                app(ComplianceObligations::class)->cancelFor(Voucher::SOURCE_TYPES[Voucher::PAYMENT], (int) $voucher->id, $reason);
            }

            $voucher->forceFill([
                'status' => DocumentStatus::CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                // ব্যাংক লেনদেনের নম্বরটা আবার খালি হয় — ভুল ভাউচার
                // বাতিল করে একই TrxID নিয়ে সঠিকটা তোলা রোজকার কাজ, আর
                // ধরে রাখলে ওই টাকাটা আর কখনো খাতায় উঠত না। নম্বরটা
                // `instrument_no`-তে থেকেই যায়, শুধু জোড়াটা ছাড়া পায়
                'money_account_id' => null,
            ])->save();

            // ⭐ যে কাগজ এই ভাউচারে টাকা নিয়েছিল সে নিজের অবস্থা ফেরায় — একই লেনদেনে (অর্থ M22, ১০ অক্টোবর ২০২৬; [[VoucherCancelled]])
            event(VoucherCancelled::from($voucher));

            /*
             * ⚠️ নথিটা আবার খসড়া — নাহলে ভুল করে কাটা একটা রসিদ বাতিল
             * করার পরেও অর্থের সারিটা "পাওয়া গেছে" বলে বসে থাকত, আর
             * টাকাটা দ্বিতীয়বার কেউ চাইত না।
             */
            $this->settle($voucher, settled: false);

            return $voucher->fresh(['lines']);
        }, PostingEngine::DEADLOCK_ATTEMPTS);
    }

    /**
     * ⛔ আসল সমন্বয় বাতিল হলে তার নিজে-বসা উল্টোটাও যায় — পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (হিসাব, ঠিক ১)।
     *
     * ⓘ সমন্বয় জাবেদা তার তারিখে নিজে উল্টায় ([[AdjustingReversals]]), উল্টোটা `reversal_of_id`-এ আসলটাকে চেনে। ⚠️ আগে
     * আসলটা বাতিল করলে কেবল আসলটাই ফিরত — উল্টোটা খাতায় থেকে যেত, আর দুই খাতে উল্টো দিকে একই অঙ্ক বসে থাকত: বকেয়া
     * আয় বাতিল করলে পরের মাসের আয় সেই অঙ্কে কমেই থাকত।
     * ⭐ এখন একই লেনদেনে উল্টোটাও বাতিল হয় (তারও দাখিলা ফেরে) — দুই খাতের মোট ফল শূন্য। কোনো একটা না পারলে (বন্ধ মাস,
     * ব্যাংকে মেলানো) দুইটার কোনোটাই বাতিল হয় না, আর কারণটা বাংলায় ফেরে।
     * ⓘ উল্টোটার বাতিল-তারিখ তার নিজের তারিখের আগে পড়ে না — পেছনের তারিখের উল্টো কাগজেও খাতায় ক্রম ঠিক থাকে।
     */
    private function cancelItsAutoReversal(Voucher $voucher, string $reason, ?string $onDate): void
    {
        if (! $voucher->is_adjusting || $voucher->reversal_of_id !== null) {
            return;
        }

        $reversal = Voucher::acrossBranches()
            ->where('reversal_of_id', $voucher->id)
            ->where('status', '!=', DocumentStatus::CANCELLED)
            ->first();

        if ($reversal === null) {
            return;
        }

        $on = $onDate ?? now()->toDateString();

        if ($reversal->trx_date !== null && $reversal->trx_date->toDateString() > $on) {
            $on = $reversal->trx_date->toDateString();
        }

        if (($lock = app(OpenPeriod::class)->lockOn($on)) !== null) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.adjusting_reversal_month_locked', [
                    'no' => $reversal->document_no,
                    'month' => $lock->label(),
                ]),
            ]);
        }

        $this->cancel($reversal, __('accounts::voucher.adjusting_reversal_cancel_reason', [
            'no' => $voucher->document_no,
            'reason' => $reason,
        ]), $on);
    }

    /**
     * সহজ ফর্ম থেকে দুই লাইনের ভাউচার।
     *
     * আদায়, পরিশোধ, খরচ ও কন্ট্রা — চারটাই আসলে "এখান থেকে ওখানে"।
     * ব্যবহারকারী দুইটা খাত ও একটা অঙ্ক দেয়; কে ডেবিট আর কে ক্রেডিট
     * সেটা এখানে ঠিক হয়, একবারের জন্য।
     *
     * এই একটা জায়গাই DMS-এর কন্ট্রা-বাগটার উত্তর: ওখানে প্রতিটা পর্দায়
     * আলাদা করে দিক ঠিক করা হত, আর একটায় উল্টো লেখা ছিল।
     *
     * @return list<array<string, mixed>>
     */
    public function twoLineEntry(string $type, int $fromAccountId, int $toAccountId, string $amount, ?string $narration = null, ?string $charge = null): array
    {
        if (bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('accounts::validation.amount_must_be_positive'),
            ]);
        }

        if ($fromAccountId === $toAccountId) {
            throw ValidationException::withMessages([
                'to_account_id' => __('accounts::validation.same_account_both_sides'),
            ]);
        }

        /*
         * "to" সবসময় ডেবিট, "from" সবসময় ক্রেডিট।
         *
         * টাকা যেখানে গেল সেটা বাড়ল (ডেবিট), যেখান থেকে এল সেটা কমল
         * (ক্রেডিট)। চারটা ধরনেই একই কথা:
         *
         *   আদায়   — টাকা এল গ্রাহক থেকে, গেল ক্যাশে
         *   পরিশোধ — টাকা এল ক্যাশ থেকে, গেল সরবরাহকারীর হিসাবে
         *   খরচ    — টাকা এল ক্যাশ থেকে, গেল খরচের খাতে
         *   কন্ট্রা  — টাকা এল ক্যাশ থেকে, গেল ব্যাংকে
         *
         * পর্দার লেবেল আলাদা হতে পারে, কিন্তু হিসাবটা এক।
         */
        if (bccomp($charge ?? '0', '0', 4) <= 0) {
            return [
                ['account_id' => $toAccountId, 'debit' => $amount, 'credit' => '0', 'narration' => $narration],
                ['account_id' => $fromAccountId, 'debit' => '0', 'credit' => $amount, 'narration' => $narration],
            ];
        }

        if (in_array($type, [Voucher::PAYMENT, Voucher::EXPENSE], true)) {
            return $this->paidWithCharge($toAccountId, $fromAccountId, $amount, (string) $charge, $narration);
        }

        return $this->withCharge($toAccountId, $fromAccountId, $amount, (string) $charge, $narration);
    }

    /**
     * টাকা **বেরোনোর** সময় ব্যাংক বা MFS যা কাটে — তিনটা সারি, ২৮ সেপ্টেম্বর ২০২৬।
     *
     * ── ⭐ সমন্বয়কারীর সিদ্ধান্ত (abos-69) ──────────────────────────────
     * চার্জ কোম্পানির, সরবরাহকারীর নয়:
     *
     *   বিকাশে ৯০০ দেওয়া · চার্জ ৫
     *   → দেনা ডেবিট ৯০০ · ৫২১১ ডেবিট ৫ · বিকাশ ক্রেডিট ৯০৫
     *
     * ⛔ আগে সব চার্জ [[withCharge()]]-এ যেত, যা লেখা হয়েছিল টাকা **ঢোকার**
     * জন্য: চার্জের খাত বাছত যেখানে টাকা গেল তা দেখে — পরিশোধে সেটা দেনার
     * খাত, তাই ভুলবার্তা দিয়ে থামত, আর সরাসরি ক্রয়ের "এখনই দেওয়া"-র চার্জ
     * খাতায় উঠতই না। ⓘ এখানে খাত আসে যেখান থেকে টাকা বেরোল তা দেখে।
     * ⚠️ দেনা কমে কেবল অঙ্কে — চার্জ দেনায় মিশলে সরবরাহকারীর খাতায় এমন
     * টাকা "পরিশোধ" দেখাত যা তিনি কোনোদিন পাননি।
     *
     * @return list<array<string, mixed>>
     */
    private function paidWithCharge(
        int $toAccountId,
        int $fromAccountId,
        string $amount,
        string $charge,
        ?string $narration,
    ): array {
        $chargeAccount = $this->chargeAccountFor(Account::query()->find($fromAccountId));

        return [
            [
                'account_id' => $toAccountId,
                'debit' => $amount,
                'credit' => '0',
                'narration' => $narration,
            ],
            [
                'account_id' => (int) $chargeAccount->id,
                'debit' => $charge,
                'credit' => '0',
                'narration' => $narration,
            ],
            [
                'account_id' => $fromAccountId,
                'debit' => '0',
                'credit' => bcadd($amount, $charge, 4),
                'narration' => $narration,
            ],
        ];
    }

    /**
     * চার্জের খরচের খাত — টাকার খাত ব্যাংক হলে ৫২১০, MFS হলে ৫২১১।
     *
     * ⛔ নগদে চার্জ হয় না ([[withCharge()]]-এর মন্তব্য), তাই অন্য সব খাতে থামে।
     * ⓘ public — খরচের লাইনের জাবেদাও একই খাত বাছে ([[ExpenseLedger]]); নিয়ম এক জায়গায়।
     */
    public function chargeAccountFor(?Account $money): Account
    {
        $code = match (true) {
            $money?->isMfs() === true => StandardChart::MFS_CHARGES,
            $money?->isBank() === true => StandardChart::BANK_CHARGES,
            default => null,
        };

        if ($code === null) {
            throw ValidationException::withMessages([
                'charge_amount' => __('accounts::validation.charge_needs_a_bank_or_mfs'),
            ]);
        }

        return StandardChart::find($code)
            ?? throw ValidationException::withMessages([
                'charge_amount' => __('accounts::validation.charge_account_missing', ['code' => $code]),
            ]);
    }

    /**
     * ব্যাংক বা MFS চার্জ কেটে রাখলে তিনটা সারি।
     *
     * ── ⭐ মালিকের নিয়ম, ১৪ সেপ্টেম্বর ২০২৬ ─────────────────────────
     * **যা পাঠানো হলো তাই মূলধন**, যা ঢুকল তা নয়।
     *
     *   ৮,০০০ পাঠালেন · ২০ কাটল
     *   → ব্যাংক ডেবিট ৭,৯৮০ · চার্জ ডেবিট ২০ · মূলধন ক্রেডিট ৮,০০০
     *
     * ⛔ চার্জটা আলাদা সারি না করলে দুইটা খারাপ পথের একটা নিতে হত: হয়
     * মূলধন ৭,৯৮০ লেখা (⚠️ তখন বিনিয়োগকারীর অংশ % ভুল, আর ওটা সোজা
     * মুনাফা ভাগের হিসাব), নয় চার্জটা কোথাও না লেখা (⚠️ তখন খাতা ২০
     * টাকা মিলত না)।
     *
     * @return list<array<string, mixed>>
     */
    private function withCharge(
        int $toAccountId,
        int $fromAccountId,
        string $amount,
        string $charge,
        ?string $narration,
    ): array {
        if (bccomp($charge, $amount, 4) >= 0) {
            throw ValidationException::withMessages([
                'charge_amount' => __('accounts::validation.charge_eats_the_whole_amount'),
            ]);
        }

        $chargeAccount = $this->chargeAccountFor(Account::query()->find($toAccountId));

        /*
         * ⚠️ চার্জের খাতটা **কোডে হাতে লেখা নয়** — টাকা যে ধরনের খাতে
         * ঢুকছে তা থেকে আসে।
         *
         * ── কেন এই পার্থক্যটা রাখতেই হবে ────────────────────────────
         * ছকের মন্তব্যে কারণটা আগেই লেখা: **বিকাশ ক্যাশ-আউটে চার্জ কাটে,
         * ব্যাংক কাটে না**। দুইটা এক খাতে গেলে *"বিকাশে বছরে কত গেল"*
         * প্রশ্নের উত্তর আর বের করা যেত না — আর ডিপোর মালিকের কাছে
         * ওটাই বছরের সবচেয়ে দামি সংখ্যাগুলোর একটা।
         *
         * ⛔ নগদে চার্জ হয় না। কেউ নগদের খাতে চার্জ লিখলে সেটা নীরবে
         * ব্যাংক-চার্জের খাতে বসানোর চেয়ে থেমে যাওয়াই ভালো — নাহলে
         * ঐ খাতটায় এমন টাকা জমত যা কোনো ব্যাংক কোনোদিন কাটেনি।
         */
        return [
            [
                'account_id' => $toAccountId,
                'debit' => bcsub($amount, $charge, 4),
                'credit' => '0',
                'narration' => $narration,
            ],
            [
                'account_id' => (int) $chargeAccount->id,
                'debit' => $charge,
                'credit' => '0',
                'narration' => $narration,
            ],
            [
                'account_id' => $fromAccountId,
                'debit' => '0',
                'credit' => $amount,
                'narration' => $narration,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function replaceLines(Voucher $voucher, array $lines): void
    {
        $clean = [];

        foreach ($lines as $index => $line) {
            $accountId = (int) ($line['account_id'] ?? 0);

            if ($accountId === 0) {
                continue;
            }

            $debit = $this->money($line['debit'] ?? 0);
            $credit = $this->money($line['credit'] ?? 0);

            // দুই দিকেই শূন্য এমন সারি বাদ — ফর্মে খালি সারি রাখা
            // স্বাভাবিক, আর সেগুলো সেভ করলে ভাউচারে অর্থহীন লাইন জমত
            if (bccomp($debit, '0', 4) === 0 && bccomp($credit, '0', 4) === 0) {
                continue;
            }

            $clean[] = [
                'account_id' => $accountId,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => $line['party_id'] ?? null,
                'cost_center_id' => $line['cost_center_id'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'narration' => $line['narration'] ?? null,
                'sort_order' => $index,
            ];
        }

        if ($clean === []) {
            throw ValidationException::withMessages([
                'lines' => __('accounts::validation.no_lines'),
            ]);
        }

        $voucher->lines()->delete();
        $voucher->lines()->createMany($clean);
        $voucher->load('lines');

        $voucher->forceFill(['amount' => $voucher->totals()['debit']])->save();
    }

    /**
     * ব্যাংক বা MFS-এ গেলে লেনদেনের নম্বর লাগে, আর সেটা একবারই।
     *
     * ── কেন নিশ্চিত করার সময়, এন্ট্রির সময় নয় ───────────────────────
     * এন্ট্রির মুহূর্তে হিসাবরক্ষক লিখছেন "করিম স্টোরকে ৫০,০০০ দেব" —
     * বিকাশের TrxID তখনো **জন্মায়ইনি**। তখন বাধ্যতামূলক করলে মানুষ
     * `0` বা `-` বসিয়ে এগিয়ে যেতেন, আর **ভুল নম্বর কোনো নম্বর না
     * থাকার চেয়ে খারাপ**: ব্যাংক মেলানোর সময় ওটা দেখে সবাই ভাবে
     * মিলে গেছে।
     *
     * নিশ্চিতকরণ সেই মুহূর্ত যখন টাকা সত্যিই নড়ে। অনুমোদনের ধাপ থাকলে
     * সেটা এর আগেই ঘটে, তাই অনুমোদনকারীও নম্বরটা বসাতে পারেন — আর
     * থ্রেশহোল্ডের নিচে অনুমোদন না লাগলেও পাহারাটা থেকে যায়।
     *
     * ── নগদে চাওয়া হয় না, ব্যাংক ও MFS-এ হয় ─────────────────────────
     * নগদের কোনো TrxID নেই। চাইলে প্রতিটা নগদ ভাউচারে একটা বানানো
     * নম্বর বসত। ব্যাংকে চেক বা রেফারেন্স নম্বর থাকে, MFS-এ TrxID —
     * দুইটাই সত্যিকারের নম্বর, তাই দুইটাতেই চাওয়া হয়।
     *
     * ⛔ **আচরণ বদলায়নি।** পুরনো `is_bank` পতাকাটাই ব্যাংক ও MFS
     * দুইটাকে বোঝাত, তাই `[BANK, MFS]` লেখাটা সেই একই নিয়মের সৎ
     * বানান — নতুন কোনো নিয়ম নয়।
     *
     * ── কী আটকায়, আর কী আটকায় না ───────────────────────────────────
     * আটকায়: **একই ব্যাংক লেনদেন দুইবার খাতায় ওঠা** — হিসাবরক্ষক
     * তুললেন, ম্যানেজারও তুললেন। আটকায় না: একই বিলের বিপরীতে দুইটা
     * আলাদা পাঠানো — ওটা বিলের বরাদ্দের কাজ, আলাদা পাহারা।
     */
    /**
     * নগদ কেবল নিজের ক্যাশবাক্সে — সার্ভারের দিকের তালা।
     *
     * ── ⭐ মালিকের নিয়ম, ২১ সেপ্টেম্বর ২০২৬ ────────────────────────
     * *"cash e sudu tar nijer cash accounts e taka nite parbe, tai
     * app er dorkar nai — din sese emnite tar kachtekei buje nibe"*।
     *
     * ⚠️ নগদে অনুমোদন তুলে দেওয়ার **শর্তটাই** এই সীমা। ⛔ শর্তটা না
     * বসিয়ে অনুমোদন তুললে যে কেউ যেকোনো ক্যাশ খাতে টাকা বসাতে পারত,
     * আর দিন শেষে মেলানোর সময় ধরাই পড়ত না।
     *
     * ── ⓘ পর্দা ছাঁকা যথেষ্ট নয় ───────────────────────────────────
     * ফর্মে তালিকাটা ছাঁকা হয়েছে, কিন্তু সেটা কেবল **দেখানো**।
     * ⛔ এই অ্যাপে একবার রপ্তানি "বন্ধ" করা হয়েছিল শুধু বোতাম লুকিয়ে,
     * আর ঠিকানা টাইপ করলেই ফাইল নামত। তাই তালাটা এখানেও।
     *
     * ── ⓘ কারা ছাড় পান ───────────────────────────────────────────
     * ⚠️ কনসোল ও সিডারে কোনো ব্যবহারকারী নেই — তখন নিয়মটা চলে না,
     * নাহলে মাইগ্রেশন ও ইমপোর্ট ভাঙত। ⓘ আর যাঁর কোনো বাক্স **নেই**
     * তাঁর জন্য নিয়মটা খাটে: তিনি কোনো নগদ খাতেই বসাতে পারবেন না,
     * কারণ টাকাটা কার হেফাজতে তার উত্তর থাকে না।
     */
    /**
     * ⛔ পক্ষের টাকা পক্ষের নিজের শাখায় — মালিক, ১৯ অক্টোবর ২০২৬: *"ei party super er tai eta lion e keno zabe eta bag"*।
     *
     * ⚠️ হাতে লেখা ভাউচার বসত লেখকের উপরের শাখা-বাছাইয়ে (`CompanyContext::branchId()`)। Lion বেছে রাখা লেখক Super-এর
     * গ্রাহকের রসিদ লিখলে টাকাটা Lion-এর খাতায় যেত: Super দেখলে গ্রাহক পুরো টাকা বাকি, Lion দেখলে অগ্রিম। লাইভে তিনটা
     * এমন রসিদ পাওয়া গেছে (ADI RCV-0133, RCV-0143; UB RCV-10230)।
     *
     * ⭐ এখন: পক্ষের শাখা থাকলে ভাউচার সেই শাখায় বসে। অন্য শাখা স্পষ্ট বাছলে, দুই শাখার পক্ষ এক ভাউচারে দিলে, বা পক্ষের শাখা
     * লেখকের নাগালের বাইরে হলে থামে, কারণসহ। পক্ষ নেই বা পক্ষের শাখা নেই → `null`, বাকিটা [[branchOfTheVoucher()]] ঠিক করে।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function branchOfTheParty(array $data, array $lines): ?int
    {
        $chosen = filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null;

        $pairs = [[$data['party_type'] ?? null, $data['party_id'] ?? null]];

        foreach ($lines as $line) {
            $pairs[] = [$line['party_type'] ?? null, $line['party_id'] ?? null];
        }

        $branches = array_values(array_unique(app(PartyRegistry::class)->branchesOf($pairs)));

        if ($branches === []) {
            // ⓘ পক্ষ শাখা বলে না — বাকিটা [[branchOfTheVoucher()]] ঠিক করে (স্পষ্ট বাছাই, বাক্স, উপরের শাখা)
            return null;
        }

        if (count($branches) > 1) {
            throw ValidationException::withMessages(['party_id' => __('accounts::validation.parties_in_two_branches')]);
        }

        $theirs = $branches[0];

        if ($chosen !== null && $chosen !== $theirs) {
            throw ValidationException::withMessages(['branch_id' => __('accounts::validation.party_in_other_branch', [
                'branch' => $this->branchName($theirs),
                'here' => $this->branchName($chosen),
            ])]);
        }

        $user = auth()->user();

        if ($user instanceof User && ! app(DataScope::class)->allows($user, UserDataScope::BRANCH, $theirs)) {
            throw ValidationException::withMessages(['branch_id' => __('accounts::validation.party_branch_out_of_reach', [
                'branch' => $this->branchName($theirs),
            ])]);
        }

        return $theirs;
    }

    /**
     * ⛔ নগদ বা ব্যাংকের বাক্সের টাকা বাক্সের শাখায় — মালিক, ১৯ অক্টোবর ২০২৬: *"কোনোভাবেই অন্য শাখায় নয়"* (RCV-0143)।
     *
     * ⚠️ পক্ষ ছাড়া হাতে লেখা ভাউচার (খরচ, পরিশোধ, কন্ট্রা) বসত জমা দেওয়ার মুহূর্তের উপরের শাখায়: A-র বাক্স থেকে খরচ, অথচ অন্য
     * ট্যাবে উপরে B বাছা থাকলে ভাউচার, নম্বর আর খাতার সারি B-তে — A-র নগদ কমল B-র খাতায়।
     *
     * ⭐ ক্রম (ec, ১৯ অক্টোবর ২০২৬; বিক্রয়ের কাউন্টার আর ক্রয়ের পরিশোধ নিজের কাগজের শাখা স্পষ্ট পাঠায়):
     *   ১. ডাকনেওয়ালার স্পষ্ট `branch_id`;
     *   ২. নইলে হাতে লেখায় পক্ষের নিজের শাখা ([[branchOfTheParty()]], fe-র নিয়ম);
     *   ৩. নইলে সারির খাত শাখায় বাঁধা বাক্সের হলে সেই শাখা ([[CashTill::branchesOfAccounts()]]) — লেখকের নাগালের বাইরে হলে থামে;
     *   ৪. নইলে উপরের শাখা, আগের মতো (জাবেদা, শাখাহীন বাক্স, দুই শাখার বাক্স)।
     * ⛔ ১ বা ২ শাখা ঠিক করলে, আর কোনো সারির বাক্স অন্য শাখার হলে থামে — B-র নগদ A-র খাতায় বসে না, বাক্সও চুপচাপ জেতে না।
     * শাখাহীন বাক্স যেকোনো শাখায় চলে।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function branchOfTheVoucher(array $data, array $lines, bool $byHand): ?int
    {
        $explicit = filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null;
        $party = $byHand ? $this->branchOfTheParty($data, $lines) : null;
        $tills = CashTill::branchesOfAccounts(array_map(fn (array $line) => $line['account_id'] ?? null, $lines));
        $decided = $explicit ?? $party;

        if ($decided !== null) {
            foreach ($tills as $till) {
                if ($till !== $decided) {
                    throw ValidationException::withMessages(['branch_id' => __('accounts::validation.till_in_other_branch', [
                        'branch' => $this->branchName($till),
                        'here' => $this->branchName($decided),
                    ])]);
                }
            }

            return $decided;
        }

        if (count($tills) !== 1) {
            return CompanyContext::branchId();
        }

        $till = $tills[0];
        $user = auth()->user();

        if ($byHand && $user instanceof User && ! app(DataScope::class)->allows($user, UserDataScope::BRANCH, $till)) {
            throw ValidationException::withMessages(['branch_id' => __('accounts::validation.till_branch_out_of_reach', [
                'branch' => $this->branchName($till),
            ])]);
        }

        return $till;
    }

    /**
     * ⛔ পাকা করার মুহূর্তে আবার — নিয়মের আগে লেখা খসড়া, বা সম্পাদনায় বদলানো পক্ষ ([[branchOfTheParty()]])।
     *
     * @param  array<int, list<string>>  $ownable
     */
    private function assertPartyInItsBranch(Voucher $voucher, array $ownable): void
    {
        $pairs = array_map(fn (array $line): array => [$line['party_type'], $line['party_id']], $this->ledgerLines($voucher, $ownable));

        foreach (app(PartyRegistry::class)->branchesOf($pairs) as $branch) {
            if ((int) $voucher->branch_id !== $branch) {
                throw ValidationException::withMessages(['branch_id' => __('accounts::validation.party_in_other_branch', [
                    'branch' => $this->branchName($branch),
                    'here' => $this->branchName((int) $voucher->branch_id),
                ])]);
            }
        }
    }

    private function branchName(int $id): string
    {
        $branch = Branch::query()->withoutGlobalScopes()->find($id);

        return $branch !== null ? $branch->name() : '#'.$id;
    }

    private function assertCashLandsInOwnTill(Voucher $voucher): void
    {
        $userId = (int) (auth()->id() ?? 0);

        /*
         * ⓘ নগদ গোনার সমন্বয় ব্যবস্থার কাগজ — কেউ বাক্সে টাকা নেননি বা দেননি, গোনা আর খাতার তফাত খাতায় ওঠে মাত্র; অনুমোদন দেন
         * গণনাকারী ছাড়া অন্য কেউ, যিনি সাধারণত বাক্সের ধারক নন। পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️১৪;
         * [[ACashCountIsApprovedBySomeoneElseTest]])। চিহ্নটা কেবল [[CashCountService]] বসায় — ফর্ম বা অনুরোধ থেকে আসে না।
         */
        if ($userId === 0 || $voucher->origin === Voucher::ORIGIN_CASH_COUNT) {
            return;
        }

        /*
         * ⓘ কাউন্টারের ড্রয়ার থেকে সেফে বা ব্যাংকে — ক্যাশিয়ার নিজের ড্রয়ার খালি করেন, সেফের ধারক সাক্ষী হয়ে পিন দেন
         * ([[ShiftMovements]]; POS ধাপ ২)। ⛔ কেবল ঐ সেবার কাগজ, আর তাতেও ক্রেডিটের নগদ সারি ক্যাশিয়ারের নিজের ড্রয়ার হতে হয়
         * — অন্যের বাক্স থেকে টাকা বের করার পথ এটা নয়।
         */
        if ($voucher->origin === Voucher::ORIGIN_SHIFT_MOVEMENT) {
            $out = $voucher->lines->first(fn (VoucherLine $line) => bccomp((string) $line->credit, '0', 4) > 0)?->account;

            if ($out !== null && $out->isCash() && CashTill::mayUse($userId, (int) $out->id)) {
                return;
            }
        }

        /*
         * ⭐ প্রতিটা নগদ সারি — গ৩, Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬।
         *
         * ⛔ আগে কেবল প্রথম নগদ সারি দেখা হত: "Dr নিজের বাক্স / Cr সহকর্মীর বাক্স" লিখলে প্রথমটা নিজের, নিয়ম
         * খুশি — আর সহকর্মীর বাক্স খালি হত সই ছাড়া।
         */
        $cashLines = $voucher->lines
            ->map(fn (VoucherLine $line) => $line->account)
            ->filter(fn (?Account $a) => $a !== null && $a->isCash())
            ->unique('id');

        foreach ($cashLines as $cash) {
            if (CashTill::mayUse($userId, (int) $cash->id)) {
                continue;
            }

            throw ValidationException::withMessages([
                'lines' => CashTill::heldByAnyone()
                    ? __('accounts::validation.cash_not_your_till', ['account' => $cash->label()])
                    : __('accounts::validation.no_till_of_your_own'),
            ]);
        }
    }

    /**
     * টিল বা ওয়ালেটে যা নেই তা ভাউচার দিয়েও বেরোয় না — ২৭ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ লাইভ QA (hp2, TCL): ক্রয়ের পরিশোধে পাহারা বসল ([[PaymentService]]),
     * কিন্তু পরিশোধ, খরচ আর কন্ট্রা ভাউচার একই টিল থেকে টাকা বের করে — ওরা
     * এই দরজায় আসে। ⓘ নিয়ম এক জায়গায় ([[CashOnHand]]): নগদ আর MFS শূন্যের
     * নিচে নয়, ব্যাংক (CC/OD) নামতে পারে।
     *
     * ⓘ খাত ধরে **নিট** বের-হওয়া (ক্রেডিট − ডেবিট) মাপা হয়: একই টিলের দুই
     * সারি একে অন্যকে কাটে, আর টিলে টাকা ঢোকানো ভাউচার কখনো আটকায় না।
     * ⚠️ তালা id-এর ক্রমে — দুইটা কন্ট্রা উল্টো দিকে একই দুই টিল ছুঁলে
     * অন্য ক্রমে তালা নিলে একে অন্যের জন্য অপেক্ষায় আটকে যেত।
     */
    private function assertMoneyIsThere(Voucher $voucher, bool $reversing = false, ?string $on = null): void
    {
        $cash = app(CashOnHand::class);
        $out = [];

        foreach ($voucher->lines as $line) {
            if ($line->account === null || ! $cash->guards($line->account)) {
                continue;
            }

            $id = (int) $line->account_id;
            // ⓘ উল্টানোয় দিক উল্টো — যে খাতে টাকা ঢুকেছিল, সেখান থেকেই বেরোয় (ম৩)
            $leaving = $reversing
                ? bcsub((string) $line->debit, (string) $line->credit, 4)
                : bcsub((string) $line->credit, (string) $line->debit, 4);
            $out[$id] = bcadd($out[$id] ?? '0', $leaving, 4);
        }

        ksort($out);

        foreach ($out as $id => $amount) {
            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            $account = $voucher->lines->firstWhere('account_id', $id)->account;
            $cash->lock($account);

            $short = $cash->shortfall($account, $amount, $on ?? $voucher->trx_date?->toDateString());

            if ($short !== null) {
                throw ValidationException::withMessages([
                    'lines' => __('accounts::validation.not_enough_money_in', [
                        'account' => $account->label(),
                        'held' => Money::format(bcsub($amount, $short, 4)),
                        'amount' => Money::format($amount),
                    ]),
                ]);
            }
        }
    }

    /**
     * যে মাধ্যমে টাকা এল বা গেল, টাকাটা সেই ধরনের খাতেই — ২৭ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ লাইভে TCL-এ ধরা: "নগদ" বাছা, আর নগদ মূলধন বসল ১১০৫-০১ বিকাশে।
     * সার্ভার মাধ্যম আর খাতের ধরন কখনো মেলাত না, তাই দিনশেষে নগদ মেলে না
     * আর বিকাশে এমন টাকা দেখায় যা কখনো আসেনি।
     *
     * ⓘ কেবল পর্দার পাঁচটা মাধ্যমে (`Voucher::INSTRUMENTS`)। ⚠️ কাউন্টার
     * এই ঘরে পেমেন্ট-পদ্ধতির **কোড** বসায় (যেমন `CHQ`, `BKASH`) — ওগুলো এই
     * তালিকায় নেই, তাই কাউন্টারের পথ অপরিবর্তিত।
     */
    /**
     * ⛔ সরবরাহকারীর ব্যাংকে ট্রান্সফার বা নগদ জমা — তাঁর ব্যাংক তথ্য দুই হাতে সই-পাওয়া না হলে নয় (a4, ২৪ অক্টোবর ২০২৬, লাইভে ধরা)।
     *
     * ⓘ সরবরাহকারী-পরিশোধ এটা আগে থেকেই আটকাত; ভাউচারের পরিশোধ আর খরচ দিয়ে — ওয়েবে বা ফোনে — একই টাকা সই-না-পাওয়া হিসাবে চলে
     * যেত। নিয়ম সরবরাহকারীর ([[PayeeBankGuard]] → SupplierBank), এখানে কেবল ডাক: টাকা যেখানে বেরোয় (পরিশোধ, খরচ), আর পোস্টের
     * একই পথে, যা ওয়েব, ফোন আর সংশোধনের পরে আবার-পোস্ট সবাই নেয়।
     */
    private function assertPayeeBankIsSigned(Voucher $voucher): void
    {
        if (! in_array($voucher->type, [Voucher::PAYMENT, Voucher::EXPENSE], true)) {
            return;
        }

        app(\App\Core\Contracts\PayeeBankGuard::class)->assertBankPayable(
            $voucher->party_type, $voucher->party_id === null ? null : (int) $voucher->party_id, $voucher->instrument,
        );
    }

    private function assertTheWayMatchesTheAccount(Voucher $voucher): void
    {
        $way = (string) $voucher->instrument;

        if (! in_array($way, Voucher::INSTRUMENTS, true)
            || ! in_array($voucher->type, [Voucher::RECEIPT, Voucher::PAYMENT, Voucher::EXPENSE], true)) {
            return;
        }

        $money = $voucher->lines
            ->map(fn (VoucherLine $line) => $line->account)
            ->first(fn (?Account $a) => $a !== null && $a->money_kind !== null);

        if ($money === null) {
            return;
        }

        $fits = match ($way) {
            'cash' => $money->isCash(),
            'mfs' => $money->isMfs(),
            default => $money->isBank(),   // transfer · cheque · card
        };

        if (! $fits) {
            throw ValidationException::withMessages([
                'instrument' => __('accounts::validation.way_does_not_fit_account', [
                    'way' => __('accounts::instrument.'.$way),
                    'account' => $money->label(),
                ]),
            ]);
        }
    }

    /**
     * ⭐ একই টাকার খাতে একই রেফারেন্সের আগের ভাউচার — পোস্টের পাহারা আর পর্দার চলতি "আগে ব্যবহার হয়নি ✓" একই প্রশ্ন করে
     * (fe, ২৩ অক্টোবর ২০২৬; নকশার "একই খাতে আগে ব্যবহার হয়নি")। ⓘ দুই জায়গায় লিখলে একদিন পর্দা "✓" বলত আর পোস্ট আটকাত।
     *
     * ⛔ সব শাখা জুড়ে, কিন্তু কেবল নিজের কোম্পানিতে: `acrossBranches()` শুধু শাখার দেয়াল তোলে, কোম্পানির দেয়াল
     * ([[BelongsToCompany]]) থাকে — অন্য কোম্পানির একই নম্বর এখানে আসেই না, তাই তার কাগজের অস্তিত্বও কোথাও ফাঁস হয় না।
     */
    public function referenceTwin(int $accountId, string $reference, ?int $exceptId = null, ?array $facts = null): ?Voucher
    {
        return $this->sameDeposit($accountId, $reference, $exceptId, $facts)['twin'];
    }

    /**
     * ⭐ একই জমা — একই টাকা, না একই জমার ভাগ (মালিক, ২১ নভেম্বর ২০২৬: ৳১,০০,০০০ জমা, লেনদেন নম্বর 175300556, দুই ডিলারের
     * ৫০,০০০ করে — RCV-0537 আর RCV-0538 দুটোই বৈধ)।
     *
     * ⓘ আন্তর্জাতিক নিয়ম: ব্যাংকের রেফারেন্স অনন্য কেবল এক ব্যাংক খাত আর এক তারিখের ভিতরে, আর একটা জমা কয়েকজন গ্রাহকের নামে
     * ভাগ হতে পারে। তাই দুইটা রসিদ "একই টাকা" কেবল যখন চারটাই মেলে:
     *   · একই নম্বর;
     *   · একই টাকার খাত (`money_account_id`), আর দুই কাগজেই পাঠানোর মাধ্যম (`transfer_mode_id`) থাকলে একই মাধ্যম;
     *   · একই মূল্য-তারিখ (`value_date`, না থাকলে কাগজের তারিখ);
     *   · একই পক্ষ।
     * ⓘ পক্ষ আলাদা হলে সেটা জমার ভাগ — থামে না, কাগজে তথ্য হিসেবে দেখায় ("একই জমা আরও যে রসিদে")। তারিখ, খাত বা মাধ্যম আলাদা
     * হলে কোনো সম্পর্কই নেই।
     * ⛔ কেবল পাকা কাগজ ([[DocumentStatus::POSTED]]) — খসড়া বা বাতিল রসিদ কখনো থামায় না, ভাগও নয়।
     *
     * ⓘ `$facts` না দিলে (পুরনো ডাক, পক্ষ অজানা) পক্ষ বা তারিখ মেলানো যায় না — একই খাতের একই নম্বরের যেকোনো পাকা কাগজই জোড়া;
     * পর্দা কিছু না জেনে "ভাগ" বলবে না।
     *
     * @param  array{party_type?: string|null, party_id?: int|string|null, date?: mixed, transfer_mode_id?: int|string|null}|null  $facts
     * @return array{twin: Voucher|null, shared: \Illuminate\Support\Collection<int, Voucher>}
     */
    public function sameDeposit(int $accountId, string $reference, ?int $exceptId = null, ?array $facts = null): array
    {
        $date = filled($facts['date'] ?? null) ? Carbon::parse($facts['date'])->toDateString() : null;
        $mode = filled($facts['transfer_mode_id'] ?? null) ? (int) $facts['transfer_mode_id'] : null;

        $found = Voucher::acrossBranches()
            ->where('money_account_id', $accountId)
            ->where('instrument_no', trim($reference))
            ->whereIn('status', DocumentStatus::POSTED)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->when($date !== null, fn ($q) => $q->whereRaw('DATE(COALESCE(value_date, trx_date)) = ?', [$date]))
            ->when($mode !== null, fn ($q) => $q->where(fn ($m) => $m->whereNull('transfer_mode_id')->orWhere('transfer_mode_id', $mode)))
            ->orderBy('id')
            ->get();

        if ($facts === null) {
            return ['twin' => $found->first(), 'shared' => collect()];
        }

        $party = [(string) ($facts['party_type'] ?? ''), (int) ($facts['party_id'] ?? 0)];
        $sameParty = fn (Voucher $v) => [(string) ($v->party_type ?? ''), (int) ($v->party_id ?? 0)] === $party;

        return [
            'twin' => $found->first($sameParty),
            'shared' => $found->reject($sameParty)->values()->toBase(),
        ];
    }

    /**
     * ⓘ কাগজের নিজের চার কথা — [[sameDeposit()]]-এর প্রশ্নে। মূল্য-তারিখ না থাকলে কাগজের তারিখ।
     *
     * @return array{party_type: string|null, party_id: int|null, date: string|null, transfer_mode_id: int|null}
     */
    public function depositFacts(Voucher $voucher): array
    {
        $date = $voucher->value_date ?? $voucher->trx_date;

        return [
            'party_type' => filled($voucher->party_type) ? (string) $voucher->party_type : null,
            'party_id' => filled($voucher->party_id) ? (int) $voucher->party_id : null,
            'date' => $date === null ? null : Carbon::parse($date)->toDateString(),
            'transfer_mode_id' => filled($voucher->transfer_mode_id) ? (int) $voucher->transfer_mode_id : null,
        ];
    }

    /**
     * ⭐ একই জমার অন্য রসিদ — কাগজের পাতায় একটা সারি ("একই জমা আরও যে রসিদে: RCV-0538"), নোটিশের ফিতা নয়।
     *
     * ⓘ খাতটা মাথায় বসে পোস্টের মুহূর্তে; খসড়ায় তখনো নেই, তাই টাকার সারির ব্যাংক/MFS খাত থেকে। নগদ বা নম্বরহীন কাগজে খালি।
     *
     * @return \Illuminate\Support\Collection<int, Voucher>
     */
    public function sharedDeposit(Voucher $voucher): \Illuminate\Support\Collection
    {
        $reference = trim((string) $voucher->instrument_no);

        if ($reference === '' || $voucher->isCancelled()) {
            return collect();
        }

        $accountId = $voucher->money_account_id !== null
            ? (int) $voucher->money_account_id
            : $voucher->loadMissing('lines.account')->lines
                ->map(fn (VoucherLine $line) => $line->account)
                ->first(fn (?Account $a) => $a !== null && ($a->isBank() || $a->isMfs()))?->id;

        if ($accountId === null) {
            return collect();
        }

        return $this->sameDeposit((int) $accountId, $reference, (int) $voucher->id, $this->depositFacts($voucher))['shared'];
    }

    /**
     * ⭐ পোস্টের আগে খাতায় যা যাবে — কিছু না লিখে (fe, ২৩ অক্টোবর ২০২৬; নকশার "খাতায় যা যাবে")।
     *
     * ⓘ না-রাখা একটা ভাউচারে সারিগুলো বসিয়ে পোস্টের একই [[ledgerLines()]] — মাথার পক্ষ কোন সারিতে নামে সেই নিয়মসহ। সারিগুলো
     * আসে [[VoucherWriter::linesFor()]] থেকে, যা জমা আর ফোনও ডাকে; তাই প্রিভিউ আর খাতা কখনো আলাদা নয়।
     *
     * ⓘ শাখাও পোস্টের একই [[branchOfTheVoucher()]] থেকে — পক্ষ বা বাক্স অন্য শাখার হলে পোস্ট যে বার্তায় থামত, প্রিভিউও সেই
     * ValidationException ছোড়ে।
     *
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @return array{branch_id: int|null, lines: list<array<string, mixed>>}
     */
    public function ledgerPreview(array $header, array $lines): array
    {
        $branchId = $this->branchOfTheVoucher($header, $lines, true);

        $paper = (new Voucher)->forceFill([
            'type' => $header['type'] ?? null,
            // ⛔ পোস্টের একই শাখা — না দিলে পক্ষের শাখার পাহারা ০ শাখার সাথে মেলাত, আর শাখাওয়ালা প্রতিটা পক্ষের প্রিভিউ ফিরত (লাইভে ধরা, ২৫ অক্টোবর ২০২৬)
            'branch_id' => $branchId,
            'party_type' => $header['party_type'] ?? null,
            'party_id' => $header['party_id'] ?? null,
            'narration' => $header['narration'] ?? null,
            'instrument' => $header['instrument'] ?? null,
            'instrument_no' => $header['instrument_no'] ?? null,
            // ⓘ একই জমার প্রশ্নের তারিখ আর মাধ্যম — পোস্টের একই কথা ([[sameDeposit()]]); নাহলে প্রিভিউ ভাগকে জোড়া বলত
            'trx_date' => $header['trx_date'] ?? null,
            'value_date' => $header['value_date'] ?? null,
            'transfer_mode_id' => $header['transfer_mode_id'] ?? null,
        ]);
        // ⓘ সম্পাদনায় নিজের নম্বর নিজের সাথে "আগে বসেছে" নয়
        if (filled($header['voucher_id'] ?? null)) {
            $paper->id = (int) $header['voucher_id'];
        }
        $accounts = Account::query()->whereKey(array_map(fn (array $l) => (int) ($l['account_id'] ?? 0), $lines))->get()->keyBy('id');
        $paper->setRelation('lines', collect($lines)->map(fn (array $l) => (new VoucherLine)->setRelation('account', $accounts->get((int) ($l['account_id'] ?? 0)))->forceFill([
            'account_id' => (int) ($l['account_id'] ?? 0),
            'debit' => (string) ($l['debit'] ?? '0'),
            'credit' => (string) ($l['credit'] ?? '0'),
            'party_type' => $l['party_type'] ?? null,
            'party_id' => $l['party_id'] ?? null,
            'cost_center_id' => $l['cost_center_id'] ?? null,
            'narration' => $l['narration'] ?? null,
        ])));

        /*
         * ⛔ পোস্ট যে কারণে থামত, প্রিভিউও সেই কারণে থামে — পোস্টের একই পাহারা, যেগুলো কেবল ফর্মের উপর দাঁড়ায় ([[post()]]):
         * আদায়ে চেক নয়, সারি পোস্টযোগ্য, হাতের চেক নয়, নগদ নিজের বাক্সে, পদ্ধতি খাতের সাথে মেলে, পক্ষ নিজের শাখায়, আর
         * রেফারেন্সের নিয়ম। ⓘ নাহলে "MFS" বেছে নগদের খাতে প্রিভিউ সুন্দর সারি দেখাত, অথচ পোস্ট ফেরাত।
         */
        $ownable = $this->accountsThatHoldAParty();
        $this->assertNoChequeReceived((string) $paper->type, $paper->instrument);
        $this->assertLinesArePostable($paper);
        $this->assertNoChequeInHandByHand($paper);
        $this->assertCashLandsInOwnTill($paper);
        $this->assertTheWayMatchesTheAccount($paper);
        $this->assertPayeeBankIsSigned($paper);
        $this->assertPartyInItsBranch($paper, $ownable);
        $this->bankReferenceAccount($paper);

        return ['branch_id' => $branchId, 'lines' => $this->ledgerLines($paper, $ownable)];
    }

    private function assertBankReferenceIsFree(Voucher $voucher): void
    {
        $account = $this->bankReferenceAccount($voucher, lock: true);

        if ($account === null) {
            return;
        }

        // খাতটা মাথায় বসে, কারণ অনন্যতার ইনডেক্সও মাথার উপর — লাইনে
        // বসালে দুই লাইনের ভাউচারে নিয়মটা কোন লাইনের তা বলা যেত না
        $voucher->forceFill(['money_account_id' => $account->id])->save();
    }

    /**
     * ⭐ রেফারেন্সের নিয়ম, কিছু না লিখে — থাকতেই হবে, অর্থপূর্ণ হতে হবে, আর একই খাতে আগে বসেনি (পোস্ট আর "খাতায় যা যাবে"
     * একই কথা বলে; cb, ২৩ অক্টোবর ২০২৬)। ⓘ ফেরে নম্বরের টাকার খাত, নগদ বা জাবেদায় null।
     */
    private function bankReferenceAccount(Voucher $voucher, bool $lock = false): ?Account
    {
        $account = $voucher->lines
            ->map(fn (VoucherLine $line) => $line->account)
            ->first(fn (?Account $a) => $a !== null && ($a->isBank() || $a->isMfs()));

        // নগদ, বা টাকার কোনো ব্যাংক-খাত নেই (জাবেদা) — প্রশ্নই ওঠে না
        if ($account === null) {
            return null;
        }

        $reference = trim((string) $voucher->instrument_no);

        if ($reference === '') {
            throw ValidationException::withMessages([
                'instrument_no' => __('accounts::validation.bank_reference_required', [
                    'account' => $account->label(),
                ]),
            ]);
        }

        /*
         * ⛔ অর্থহীন নম্বর নয় — ২৭ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ নম্বরটা পোস্টের মুহূর্তে চাওয়ার কারণই ছিল যে আগে চাইলে মানুষ
         * `0` বসিয়ে এগিয়ে যেতেন। ⚠️ তাই এখানেও সেই ফাঁক বন্ধ: অন্তত চারটা
         * অক্ষর বা অঙ্ক, আর কেবল শূন্য বা চিহ্ন নয়। ⓘ দুইবার ব্যবহারের
         * পাহারা নিচে আগের মতোই।
         */
        $meaningful = preg_replace('/[^\p{L}\p{N}]/u', '', $reference);

        if (mb_strlen($meaningful) < 4 || preg_match('/^0+$/', $meaningful) === 1) {
            throw ValidationException::withMessages([
                'instrument_no' => __('accounts::validation.bank_reference_meaningless', [
                    'reference' => $reference,
                ]),
            ]);
        }

        /*
         * ⛔ সব শাখা জুড়ে — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️১৩)। ⓘ টাকার খাতা আর অনন্যতার ইনডেক্স গোটা কোম্পানির, অথচ খোঁজ
         * ছিল দেখার শাখার দেয়ালে: অন্য শাখার ভাউচারে একই TrxID থাকলে পরিষ্কার বার্তার বদলে ডেটাবেসের ভাঙা ভুল আসত।
         */
        /*
         * ⛔ টাকার খাতের সারিতে তালা — পোস্টের লেনদেনে (২১ নভেম্বর ২০২৬)। ⓘ আগে ডেটাবেসের `vouchers_bank_reference_unique` শেষ পাহারা
         * ছিল; জমার ভাগ বৈধ হওয়ায় সেটা আর অনন্য নয় (একই খাত আর নম্বরে দুই ডিলার)। তাই একই মুহূর্তে একই জমা দুই হাতে পোস্ট হলে
         * দ্বিতীয়জন অপেক্ষা করেন, তারপর প্রথমটাকে দেখে থামেন। প্রিভিউ কিছু লেখে না, তালাও নেয় না।
         */
        if ($lock) {
            Account::query()->whereKey($account->id)->lockForUpdate()->first();
        }

        /*
         * ⭐ একই টাকা কেবল একই নম্বর + একই খাত/মাধ্যম + একই মূল্য-তারিখ + একই পক্ষ, আর কেবল পাকা কাগজে ([[sameDeposit()]]; মালিক,
         * ২১ নভেম্বর ২০২৬)। ⓘ অন্য পক্ষের একই নম্বর জমার ভাগ — থামে না, কাগজের পাতায় তথ্যের সারি।
         */
        $twin = $this->referenceTwin((int) $account->id, $reference, $voucher->id === null ? null : (int) $voucher->id, $this->depositFacts($voucher));

        if ($twin !== null) {
            throw ValidationException::withMessages([
                'instrument_no' => __('accounts::validation.bank_reference_used', [
                    'reference' => $reference,
                    'no' => $twin->document_no,
                ]),
            ]);
        }

        return $account;
    }

    /**
     * ⭐ যে খাতগুলো কারো নামে বসে, আর কোন ধরনের পক্ষ — খাতের নিজের "পক্ষ রাখে" ধর্ম থেকে (cb, অডিট হিসাব ⚠️১২, 9a5d265e;
     * fe-র "এক সত্য", ৭ অক্টোবর ২০২৬)।
     *
     * ⓘ দুই জায়গায় খাটে: পোস্টে মাথার পক্ষ কোন সারিতে নামে ([[ledgerLines()]] — কেবল যে খাত ঐ ধরন নেয়), আর হাতে লেখা জাবেদায়
     * "পক্ষ লাগবে" ([[assertTemplate()]])। ⛔ আগে এখানে চারটা পরিবারের নিজের তালিকা ছিল (১১১০, ২১১০, ১১৭০, ১১৩১) — খাতের
     * ধর্ম আর এই তালিকা একদিন আলাদা হতো। ⓘ ধর্ম গ্রুপসহ ফেরে; গ্রুপে দাখিলা বসেই না ([[assertLinesArePostable()]])।
     *
     * @return array<int, list<string>> খাতের id => যে ধরনের পক্ষ নেয়
     */
    private function accountsThatHoldAParty(): array
    {
        // ⓘ দল বাদ — দলে দাখিলা বসেই না, আর সারির খাত সবসময় ঘর ([[MoneyNeverLandsOnAGroupAccountTest]])
        return Account::query()->holdingParty()->postable()->get(['id', 'party_types'])
            ->mapWithKeys(fn (Account $a) => [(int) $a->id => array_values((array) $a->party_types)])
            ->all();
    }

    /**
     * পোস্ট করার আগে শেষ যাচাই।
     *
     * PostingEngine ভারসাম্য দেখে, কিন্তু "গ্রুপ খাতে এন্ট্রি বসে না" ও
     * "নিষ্ক্রিয় খাতে নতুন এন্ট্রি নয়" — এগুলো হিসাবের ছকের নিয়ম, আর
     * সেগুলো এই মডিউলের দায়িত্ব।
     */
    /** @return list<int> হাতধারের খাত আর নিচের সব ([[StandardChart::HAND_LOAN]]) */
    private function handLoanIds(): array
    {
        return array_map('intval', StandardChart::find(StandardChart::HAND_LOAN)?->selfAndDescendants()->pluck('id')->all() ?? []);
    }

    private function assertLinesArePostable(Voucher $voucher): void
    {
        $handLoans = null;

        foreach ($voucher->lines as $line) {
            $account = $line->account;

            if ($account === null) {
                throw ValidationException::withMessages([
                    'lines' => __('accounts::validation.account_missing'),
                ]);
            }

            if ($account->is_group) {
                throw ValidationException::withMessages([
                    'lines' => __('accounts::validation.group_cannot_take_entries'),
                ]);
            }

            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    'lines' => __('accounts::validation.inactive_account', ['name' => $account->label()]),
                ]);
            }

            /*
             * ⛔ খরচের ভাউচারে কেবল-সফটওয়্যারের খাত নয় — বিক্রিত মালের খরচ, অবচয়, দেওয়া ছাড় … ([[StandardChart::ENGINE_ONLY_EXPENSES]];
             * মালিক, ২৪ অক্টোবর ২০২৬, fe)। ⓘ পর্দার তালিকা থেকে সরানো হয়েছে; এখানে ফোন, পুরনো খসড়া আর হাতে-বানানো ডাকের জন্য।
             * ⓘ কেবল খরচের দিক (ডেবিট) — জাবেদায় হিসাবরক্ষকের সংশোধন খোলা।
             */
            if ($voucher->type === Voucher::EXPENSE && bccomp((string) $line->debit, '0', 4) > 0
                && app(StandardChart::class)->isEngineOnlyExpense($account)) {
                throw ValidationException::withMessages([
                    'lines' => __('accounts::validation.engine_only_expense', ['name' => $account->label()]),
                ]);
            }

            /*
             * ⛔ হাতধারে মানুষের নাম বাধ্য — লাইভের রাতের যাচাই, ১৩ অক্টোবর ২০২৬ (AVA RCV-0001: টাকা-গ্রহণের ভাউচারে ১১৭০ বেছে নাম
             * ছাড়া ৯,০০০; [[AHandLoanLineNamesItsPersonTest]])। ⓘ নাম ছাড়া হাতধার কার কাছে পাওনা কেউ বলতে পারে না, আর হাতধার খাতের জের
             * মানুষদের যোগের সাথে আর মেলে না। নাম সারিতে, নয়তো মাথার পক্ষ "ব্যক্তি" হলে সেটা।
             */
            if (in_array((int) $account->id, $handLoans ??= $this->handLoanIds(), true)
                && blank($line->party_id)
                && ! ($voucher->party_type === 'person' && filled($voucher->party_id))) {
                throw ValidationException::withMessages([
                    'lines' => __('accounts::validation.hand_loan_needs_person', ['name' => $account->label()]),
                ]);
            }
        }

        if (! $voucher->isBalanced()) {
            $t = $voucher->totals();

            throw ValidationException::withMessages([
                'lines' => __('accounts::validation.not_balanced', [
                    'debit' => Money::format($t['debit']),
                    'credit' => Money::format($t['credit']),
                ]),
            ]);
        }
    }

    private function assertEditable(Voucher $voucher): void
    {
        if (! $voucher->isEditable()) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.posted_cannot_edit', ['no' => $voucher->document_no]),
            ]);
        }
    }

    /**
     * ১১০৪ "হাতে চেক" কেবল কাউন্টার আর রেজিস্টার ভরে — হাতের ভাউচার নয়, ২৮ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ ফাঁকটা: [[assertNoChequeReceived()]] কেবল আদায়ের "চেক" মাধ্যম দেখে।
     * জাবেদায় সরাসরি Dr ১১০৪ লিখলে বা অন্য মাধ্যম বেছে ১১০৪-এ টাকা নিলে
     * খাতায় "হাতে চেক" বাড়ত, অথচ রেজিস্টারে কোনো চেক নেই — জমা, পাশ
     * বা ফেরতের কোনো বোতাম ওই টাকা কোনোদিন ছুঁতে পারত না।
     *
     * ⓘ ছাড় কেবল কাউন্টারের (`origin` = counter): ওর পোস্টের পরেই চেকটা
     * রেজিস্টারে ওঠে ([[DirectSaleService::postCounterVoucher()]])। রেজিস্টার
     * নিজে খাতায় লেখে PostingEngine দিয়ে, এই দরজা দিয়ে নয়।
     */
    private function assertNoChequeInHandByHand(Voucher $voucher): void
    {
        if ($voucher->origin === Voucher::ORIGIN_COUNTER) {
            return;
        }

        $intoChequesInHand = $voucher->lines->contains(
            fn (VoucherLine $line) => $line->account?->code === StandardChart::CHEQUES_IN_HAND
                && bccomp((string) $line->debit, '0', 4) > 0,
        );

        if ($intoChequesInHand) {
            throw ValidationException::withMessages([
                'lines' => __('accounts::validation.cheque_only_through_register'),
            ]);
        }
    }

    /**
     * রসিদ ভাউচারে চেক নয় — মালিকের নিয়ম, ২৬ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ আগে "চেক" বাছলে টাকা সেদিনই সরাসরি ব্যাংকে বা নগদে বসত, চেকের
     * খাতায় কোনো সারি ছাড়া — পাশের অপেক্ষা নেই, ফেরত লেখার উপায়ও নেই।
     * ⭐ গৃহীত চেক ঢোকে কেবল চেকের খাতা দিয়ে ([[ChequeService::create()]]),
     * আর খাতায় বসে পাশের দিন। ⓘ নিজের দেওয়া চেক (পরিশোধ) আগের মতোই চলে।
     */
    private function assertNoChequeReceived(string $type, mixed $instrument): void
    {
        if ($type === Voucher::RECEIPT && $instrument === 'cheque') {
            throw ValidationException::withMessages([
                'instrument' => __('accounts::validation.cheque_only_through_register'),
            ]);
        }
    }

    /**
     * ⭐ ধরনের ছাঁচ — ভাউচারের আন্তর্জাতিক পরিকল্পনা, অংশ ৩ক (৭ অক্টোবর ২০২৬)।
     *
     *   জাবেদা  — নগদ/ব্যাংক/মোবাইল খাত নয় (টাকা নড়লে সেটা কনট্রা, আদায় বা পরিশোধ)
     *   কনট্রা  — কেবল নগদ/ব্যাংক/মোবাইল খাত (নিজের টাকা এক জায়গা থেকে আরেক জায়গায়); ছাড় কেবল বদলির চার্জের খাত
     *   আদায়   — টাকা ঢোকে: অন্তত একটা টাকার খাতে ডেবিট, কোনো টাকার খাতে ক্রেডিট নয়
     *   পরিশোধ  — টাকা বেরোয়: অন্তত একটা টাকার খাতে ক্রেডিট, কোনো টাকার খাতে ডেবিট নয়
     *   খরচ    — টাকা বেরোয় **অথবা** দেনা তৈরি হয় (পর্দার "বাকিতে" দল; পক্ষ বাধ্যতামূলক, [[VoucherRequest]]), টাকার খাতে
     *            ডেবিট কোনোটাতেই নয় (fe, ৭ অক্টোবর ২০২৬: বিকল্প ক১ — বাকিতে সেবার খরচ আন্তর্জাতিক নিয়মে সরবরাহকারীর বিল)
     *
     * ⭐ আর জাবেদায় পাওনা ও দেনার নিয়ন্ত্রণ-খাতের প্রতিটা সারি কারো নামে — সারিতে বা মাথায় পক্ষ (sub-ledger নিয়ম, fe, ৭
     * অক্টোবর ২০২৬)। ⛔ নাহলে মালিকহীন দেনা বা পাওনা বসে: প্রদেয়ের তালিকায় টাকা আছে, কাকে দিতে হবে লেখা নেই।
     *
     * ⛔ ভুল ধরনে নগদ-প্রবাহ আর রিপোর্ট ভুল হয়। ⓘ কেবল **হাতে লেখা** নতুন ও খসড়া ভাউচারে ([[create()]], [[update()]] `byHand`,
     * ভাউচারের পর্দা থেকে) — আজকের পাকা ভাউচার আর তার সংশোধন যেমন আছে থাকে; ব্যবস্থার নিজের পোস্টিং (নগদ গণনার ঘাটতি,
     * আন্তঃকোম্পানি, ভাড়ার জমা থেকে কাটা, চার্জসহ বদলি) তার সেবার নিজের ছাঁচে।
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array{0: mixed, 1: mixed}  $headerParty  মাথার পক্ষ (`party_type`, `party_id`) — জাবেদার সারি পক্ষ না বললে এটা নামে
     */
    private function assertTemplate(string $type, array $lines, array $headerParty = [null, null]): void
    {
        $ids = collect($lines)->pluck('account_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $money = Account::query()->whereKey($ids)->whereNotNull('money_kind')->pluck('id')->map(fn ($id) => (int) $id)->all();

        // ⓘ বদলির চার্জ — কনট্রার নিজের খরচ-সারি (ব্যাংক ৫২১০, মোবাইল ৫২১১), পর্দার "চার্জ" ঘর থেকে
        $charges = Account::query()->whereKey($ids)->whereIn('code', [StandardChart::BANK_CHARGES, StandardChart::MFS_CHARGES])
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $otherThanCharge = false;

        $moneyIn = '0';
        $moneyOut = '0';
        $nonMoney = false;

        foreach ($lines as $line) {
            $id = (int) ($line['account_id'] ?? 0);

            if ($id === 0) {
                continue;
            }

            if (in_array($id, $money, true)) {
                $moneyIn = bcadd($moneyIn, $this->money($line['debit'] ?? 0), 4);
                $moneyOut = bcadd($moneyOut, $this->money($line['credit'] ?? 0), 4);
            } else {
                $nonMoney = true;
                $otherThanCharge = $otherThanCharge || ! in_array($id, $charges, true);
            }
        }

        // ⓘ দেনার পরিবারে ক্রেডিট — খরচের "বাকিতে" পথ (ক১); ⭐ আর 1131-এ ক্রেডিট — "কর্মী দিলেন" (খরচের ভাউচার ১০০%, fe-র সিদ্ধান্ত ৩:
        // কর্মীর অগ্রিম আর পাওনা এক খাতে, নিট অবস্থান)
        $owed = $this->controlAccounts([StandardChart::PAYABLE_GROUP, StandardChart::EMPLOYEE_ADVANCE]);
        $owesSomeone = collect($lines)->contains(fn (array $l) => in_array((int) ($l['account_id'] ?? 0), $owed, true)
            && bccomp($this->money($l['credit'] ?? 0), '0', 4) > 0);

        $broken = match ($type) {
            Voucher::JOURNAL => $money !== [] ? 'journal' : null,
            Voucher::CONTRA => $nonMoney && $otherThanCharge ? 'contra' : null,
            Voucher::RECEIPT => bccomp($moneyIn, '0', 4) <= 0 || bccomp($moneyOut, '0', 4) > 0 ? 'receipt' : null,
            Voucher::PAYMENT => bccomp($moneyOut, '0', 4) <= 0 || bccomp($moneyIn, '0', 4) > 0 ? 'payment' : null,
            Voucher::EXPENSE => bccomp($moneyIn, '0', 4) > 0 || (bccomp($moneyOut, '0', 4) <= 0 && ! $owesSomeone) ? 'expense' : null,
            default => null,
        };

        if ($broken !== null) {
            throw ValidationException::withMessages(['lines' => __('accounts::voucher.template_'.$broken)]);
        }

        if ($type !== Voucher::JOURNAL) {
            return;
        }

        /*
         * ⓘ যে খাতগুলো কারো নামে বসে — পাওনা, দেনা, হাতধার, কর্মীর অগ্রিম (fe, ৭ অক্টোবর ২০২৬)। ⭐ খাতার সারিতে পক্ষ বসানোর
         * একই তালিকা ([[accountsThatHoldAParty()]]) — দুই তালিকা একদিন আলাদা হতো। ⓘ cb-র খাতের "পক্ষ রাখে" ধর্ম এলে ওটাই পড়বে।
         */
        $control = array_keys($this->accountsThatHoldAParty());
        $headerHasParty = filled($headerParty[0] ?? null) && filled($headerParty[1] ?? null);

        foreach ($lines as $line) {
            $id = (int) ($line['account_id'] ?? 0);

            if ($headerHasParty || ! in_array($id, $control, true)
                || (filled($line['party_type'] ?? null) && filled($line['party_id'] ?? null))) {
                continue;
            }

            throw ValidationException::withMessages(['lines' => __('accounts::voucher.template_control_needs_party', [
                'account' => (string) Account::query()->whereKey($id)->first()?->label(),
            ])]);
        }
    }

    /**
     * পাওনা/দেনার নিয়ন্ত্রণ-খাতের পরিবার — id-গুলো ([[accountsThatHoldAParty()]]-এর মতো পুরো বংশ)।
     *
     * @param  list<string>  $codes
     * @return list<int>
     */
    private function controlAccounts(array $codes): array
    {
        $ids = [];

        foreach ($codes as $code) {
            foreach (StandardChart::find($code)?->selfAndDescendants() ?? [] as $account) {
                $ids[] = (int) $account->id;
            }
        }

        return $ids;
    }

    /**
     * ⭐ লেখক ≠ পাকাকারী (maker-checker) — ভাউচারের আন্তর্জাতিক পরিকল্পনা, অংশ ৩গ (৭ অক্টোবর ২০২৬)।
     *
     * ⓘ সুইচ `accounts.voucher_maker_checker` চালু থাকলে যিনি ভাউচারটা লিখেছেন (`created_by`) তিনি নিজে পাকা করেন না —
     * পাকা করেন অন্য কেউ। ⓘ মালিক (সুপার অ্যাডমিন) একা করলে আটকায় না, নিরীক্ষায় "নিজের লেখা নিজে পাকা" দাগ পড়ে।
     * সুইচ বন্ধে আজকের আচরণ অবিকল।
     */
    /** ⓘ হাতের সম্পাদনার নিরীক্ষা-চিহ্ন — লেখক ≠ পাকাকারী এটাও গোনে ([[writerMayNotPost()]]) */
    public const EDITED_BY_HAND = 'lines_edited';

    public function writerMayNotPost(Voucher $voucher): bool
    {
        if (! (bool) app(SettingsService::class)->get(self::MAKER_CHECKER, true)) {
            return false;
        }

        $actor = (int) (Actor::userId() ?? 0);

        if ($actor === 0 || $this->actorIsOwner()) {
            return false;
        }

        /*
         * ⛔ লেখক মানে যিনি সারি লিখেছেন — বানানো বা পরে বদলানো — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬
         * ([[WhoeverRewroteAVoucherDoesNotPostItTest]])। ⓘ আগে কেবল `created_by` দেখা হত: অন্যের খসড়া খুলে ১,০০০ থেকে ৯০,০০০ করে
         * নিজেই পাকা করা যেত — একজন মানুষই শেষ কথা লিখলেন আর পাকা করলেন। হাতের প্রতিটা সম্পাদনা নিরীক্ষায় "lines_edited" রাখে
         * ([[VoucherWriter::update()]])।
         */
        return $actor === (int) ($voucher->created_by ?? 0)
            || \App\Models\AuditTrail::query()
                ->where('auditable_type', Voucher::class)
                ->where('auditable_id', $voucher->getKey())
                ->where('user_id', $actor)
                ->where('action', self::EDITED_BY_HAND)
                ->exists();
    }

    private function assertAnotherHandPosts(Voucher $voucher): void
    {
        if ($this->writerMayNotPost($voucher)) {
            throw ValidationException::withMessages([
                'status' => __('accounts::validation.maker_checker', ['no' => $voucher->document_no]),
            ]);
        }

        if ((bool) app(SettingsService::class)->get(self::MAKER_CHECKER, true)
            && (int) (Actor::userId() ?? 0) === (int) ($voucher->created_by ?? 0)) {
            app(AuditEngine::class)->recordAction($voucher, 'maker_checker_override',
                __('accounts::validation.maker_checker', ['no' => $voucher->document_no]));
        }
    }

    private function actorIsOwner(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
    }

    private function assertType(mixed $type): string
    {
        if (! in_array($type, Voucher::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => __('accounts::validation.unknown_voucher_type'),
            ]);
        }

        return $type;
    }

    /**
     * তারিখটা কোন অর্থবছরে পড়ে।
     *
     * PostingEngine নিজেও এটা করে, আর ওখানেই শেষ কথা। এখানে আগে করা
     * হয় শুধু একটা কারণে: খসড়া সংরক্ষণের সময়ও বছরটা জানা দরকার, আর
     * তখনো পোস্টিং হয়নি। ভুলের বার্তাটাও এখানে ব্যবহারকারীর ভাষায় আসে —
     * engine-এর বার্তা ডেভেলপারের জন্য লেখা।
     */
    private function resolveFinancialYear(Carbon $date): FinancialYear
    {
        $year = FinancialYear::forDate($date);

        if ($year === null) {
            throw ValidationException::withMessages([
                'trx_date' => __('accounts::validation.no_financial_year', ['date' => DateFormat::format($date)]),
            ]);
        }

        if ($year->is_closed) {
            throw ValidationException::withMessages([
                'trx_date' => __('accounts::validation.year_closed', ['year' => $year->name]),
            ]);
        }

        return $year;
    }

    /**
     * খতিয়ানে ঢোকার আগে টাকার রূপ ঠিক করা।
     *
     * ── কেন এটা দেখানোর ফরম্যাটিং নয় ────────────────────────────────
     * এই মানটা পর্দায় যায় না, **খাতায় যায়**। আগে এখানে
     * `number_format((float) $value, 4)` ছিল — অর্থাৎ ভাউচারের প্রতিটা
     * অঙ্ক ডেবিট-ক্রেডিট মেলানোর আগেই একবার float হয়ে আসত। যে জায়গাটা
     * সবচেয়ে বেশি নির্ভুলতা দাবি করে, ঠিক সেখানেই।
     */
    private function money(mixed $value): string
    {
        return Money::round($value, 4);
    }

    /**
     * টাকার খাতগুলো — আদায়, পরিশোধ ও কন্ট্রার ড্রপডাউনে যা দেখাবে।
     *
     * @return Collection<int, Account>
     */
    public function moneyAccounts(): Collection
    {
        // ⭐ অন্য শাখার টিলের খাত বাদ (৩০ সেপ্টেম্বর ২০২৬) — [[Account::scopeNotAnotherBranchsTill()]]
        return Account::query()->notAnotherBranchsTill()->money()->postable()->active()->orderBy('code')->get();
    }
}
