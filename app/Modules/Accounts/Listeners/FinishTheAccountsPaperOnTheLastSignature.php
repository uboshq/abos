<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Listeners;

use App\Core\Engines\Approval\SignedPaperFinisher;
use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Accounts\Models\AssetEvent;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Cheque;
use App\Modules\Accounts\Models\FixedAsset;
use App\Modules\Accounts\Models\InterCompanyTransfer;
use App\Modules\Accounts\Models\LoanInstalment;
use App\Modules\Accounts\Models\LoanMovement;
use App\Modules\Accounts\Models\MoneyTransfer;
use App\Modules\Accounts\Models\Note;
use App\Modules\Accounts\Models\TillHandover;
use App\Modules\Accounts\Services\AccountsSignature;
use App\Modules\Accounts\Services\AssetEventService;
use App\Modules\Accounts\Services\ChequeService;
use App\Modules\Accounts\Services\FixedAssetService;
use App\Modules\Accounts\Services\InterCompanyService;
use App\Modules\Accounts\Services\LoanService;
use App\Modules\Accounts\Services\MoneyTransferService;
use App\Modules\Accounts\Services\NoteService;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\Accounts\Services\TillHandoverService;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * ⭐ শেষ সই পড়লে হিসাবের কাগজটা নিজেই শেষ হয় — গ১, Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬ ([[AccountsSignature]])।
 *
 * ⓘ মালিকের সিদ্ধান্ত (২৭ সেপ্টেম্বর): শেষ সইয়ের পর কাউকে আবার "পাকা করুন" চাপতে হবে না। ফেরত দিলে কাগজটা খসড়াই
 * থাকে — যিনি লিখেছেন তিনি শুধরে আবার পাঠান, বা বাতিল করেন।
 */
final class FinishTheAccountsPaperOnTheLastSignature
{
    /**
     * ⛔ কাজটা কাগজের নিজের শাখায় চলে (fe, ১৩ অক্টোবর ২০২৬; [[ALoanMovesMoneyOnlyOnceSignedTest]])। ⚠️ কাগজ খোঁজা আগেই দেয়াল ছাড়া
     * ছিল (নিচে), কিন্তু ভেতরের সেবা আবার শাখার দেয়াল দিয়ে তালা দেয় — ঋণ, বাক্স, নোট। সইকারীর হেডারে অন্য শাখা থাকলে সেখানে
     * "পাওয়া যায়নি", আর কাগজ চিরকাল সইয়ের অপেক্ষায়। ⓘ শাখাহীন কাগজে যেমন ছিল তেমন।
     */
    public function handle(ApprovalDecided $event): void
    {
        // ⓘ অন্য মডিউলের সইয়ে বাড়তি খোঁজা নয় — কেবল ক্রেডিট নোটের মালিকের ছাড়ের সই বাদে (নকশা v5, [[NoteService::waitsForASignature()]])
        if (($event->payload['module'] ?? null) !== AccountsSignature::MODULE && ! $this->isACreditNoteDiscount($event)) {
            return;
        }

        $approval = Approval::query()->find((int) ($event->payload['approval_id'] ?? 0));
        $type = $approval === null ? '' : (Relation::getMorphedModel((string) $approval->approvable_type) ?? (string) $approval->approvable_type);
        $branchId = $type !== '' && class_exists($type)
            ? $type::query()->withoutGlobalScope('user-branch')->find($approval->approvable_id)?->getAttribute('branch_id')
            : null;

        CompanyContext::inBranch($branchId === null ? null : (int) $branchId, fn () => $this->decide($event));
    }

    private function decide(ApprovalDecided $event): void
    {
        $action = (string) ($event->payload['action'] ?? '');

        // ⓘ `transfer` — স্থানান্তরের সই এখন হস্তান্তরের আগে (Accounts-Finance অডিট ম৬); চাবিটা পুরনো, তাই ACTIONS-এর বাইরে
        if (! $this->isACreditNoteDiscount($event) && (($event->payload['module'] ?? null) !== AccountsSignature::MODULE
            || (! in_array($action, AccountsSignature::ACTIONS, true) && $action !== 'transfer'))) {
            return;
        }

        $approval = Approval::query()->find((int) ($event->payload['approval_id'] ?? 0));

        if ($approval === null) {
            return;
        }

        /*
         * ⛔ সই দেওয়া মানুষের হেডারের শাখা দিয়ে নয় — fixed-assets রিভিউ, ১১ অক্টোবর ২০২৬। ⓘ `approvable` সম্পর্কটা সইদাতার শাখার
         * দেয়াল দিয়ে পড়ত: হেডারে A বাছা মালিক B-র সম্পদের শেষ সই দিলে কাগজ "নেই", কিছুই বসত না — সই APPROVED, কাগজ চিরকাল অপেক্ষায়।
         * কোম্পানির দেয়াল থাকে।
         */
        $type = Relation::getMorphedModel((string) $approval->approvable_type) ?? (string) $approval->approvable_type;
        $paper = class_exists($type) ? $type::query()->withoutGlobalScope('user-branch')->find($approval->approvable_id) : null;

        /*
         * ⓘ সই ফেরত — খাতায় কিছুই ওঠেনি: ঋণের অপেক্ষার সারি প্রত্যাখ্যাত (অডিট, ১০ অক্টোবর ২০২৬); সম্পদের ঘটনা বাতিল, অপেক্ষার
         * নিবন্ধন মুছে যায়, নইলে সম্পদ চিরকাল আটকে থাকত (fixed-assets রিভিউ, ১১ অক্টোবর ২০২৬)।
         */
        if ($approval->status === Approval::REJECTED) {
            match (true) {
                $paper instanceof LoanMovement => app(LoanService::class)->rejectSigned($paper),
                $paper instanceof AssetEvent => app(AssetEventService::class)->rejectSigned($paper),
                $paper instanceof FixedAsset && in_array($approval->action, [AccountsSignature::FIXED_ASSET_REGISTER, AccountsSignature::FIXED_ASSET_OPENING], true)
                    => app(FixedAssetService::class)->rejectRegistered($paper),
                default => null,
            };

            return;
        }

        if ($approval->status !== Approval::APPROVED) {
            return;
        }

        // ⭐ ঋণের তোলা, শোধ, সুদ — অপেক্ষার সারি এবার খাতায় ([[LoanService::finishSigned()]])
        if ($paper instanceof LoanMovement) {
            app(LoanService::class)->finishSigned($paper);

            return;
        }

        // ⭐ ঋণের কিস্তি — সই চাওয়ার মুহূর্তের তথ্যেই, আর কেবল এখনো বাকি থাকলে (একই সই দুইবার এলে কিছুই নয়)
        if ($paper instanceof LoanInstalment) {
            $signed = (array) ($approval->payload ?? []);

            if (! $paper->isPaid()) {
                app(LoanService::class)->payInstalment($paper, (int) ($signed['from_account_id'] ?? 0), $signed['on'] ?? null, isset($signed['amount']) ? (string) $signed['amount'] : null);
            }

            return;
        }

        // ⭐ নোটের উল্টানোর অনুমোদন — পোস্টের অনুমোদন নয়, `reverse` চিহ্ন দেখে
        if ($paper instanceof Note && (((array) $approval->payload)['reverse'] ?? false) === true) {
            app(\App\Modules\Accounts\Services\AccountsReversalService::class)->finishNote($paper, $approval);

            return;
        }

        // ⭐ স্টক ছাড়া ভাউচারের উল্টানোর অনুমোদন — পোস্টের অনুমোদন নয়, `reverse` চিহ্ন দেখে
        if ($paper instanceof \App\Modules\Accounts\Models\TradeVoucher && (((array) $approval->payload)['reverse'] ?? false) === true) {
            app(\App\Modules\Accounts\Services\AccountsReversalService::class)->finishTradeVoucher($paper, $approval);

            return;
        }

        // ⭐ স্টক ছাড়া বিক্রয়/ক্রয় ভাউচার — শেষ সইয়ে খাতায় (নকশা v5); খসড়া থাকলেই
        if ($paper instanceof \App\Modules\Accounts\Models\TradeVoucher && $paper->isDraft()) {
            app(\App\Modules\Accounts\Services\TradeVoucherService::class)->confirm($paper);

            return;
        }

        // ⭐ ড্যামেজ পাসের তালিকা — শেষ সইয়ে প্রতিটা সারির ক্রেডিট নোট (মালিক, ২৫ ডিসেম্বর ২০২৬); খসড়া থাকলেই
        if ($paper instanceof \App\Modules\Accounts\Models\DamagePass && $paper->isDraft()) {
            app(\App\Modules\Accounts\Services\DamagePassService::class)->post($paper);

            return;
        }

        // ⓘ খসড়া থাকলেই — একই সই দুইবার ঘটনা পাঠালে বা কেউ হাতে আগেই পাকা করলে দ্বিতীয়বার কিছু হয় না
        if ($paper instanceof Note && $paper->isDraft()) {
            app(NoteService::class)->confirm($paper);

            return;
        }

        // ⓘ খোলা জের একবারই ওঠে — আগে উঠে থাকলে [[OpeningBalanceService::forAccount()]] নিজেই কিছু করে না
        if ($paper instanceof CashTill && $paper->account !== null) {
            /*
             * ⛔ সই যে বাক্স আর যে অঙ্ক দেখে দেওয়া, খাতায় কেবল সেটাই — হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬
             * ([[ATillOpeningIsPostedOnlyAsSignedTest]])। ⓘ অঙ্কটা থাকে খাতের `opening_balance`-এ, বাক্সের ছাপের বাইরে; আগে শেষ সই
             * খাতের **এখনকার** অঙ্ক পোস্ট করত। ⓘ মালিক বা শাখা অপেক্ষার মাঝে আর বদলায় না ([[CashTillService::update()]]); বাক্সের
             * বাকি ঘর (নাম, প্রধান কি না) খোলার জেরের কথা নয়, তাই এখানে কেবল অঙ্ক মেলানো হয়।
             */
            if (bccomp((string) $paper->account->opening_balance, (string) $approval->amount, 4) !== 0) {
                app(SignedPaperFinisher::class)->refuseChanged($paper, $event->actorId, route('accounts.till.show', $paper));

                return;
            }

            app(OpeningBalanceService::class)->forAccount($paper->account);

            return;
        }

        // ⓘ সই চাওয়ার মুহূর্তের তথ্য সইয়ের সারিতেই ([[DocumentApproval::stopping()]]-এর `payload`)
        if ($paper instanceof FixedAsset) {
            $signed = (array) ($approval->payload ?? []);

            match ($approval->action) {
                // ⓘ পুরনো খাতার জের তোলাও একই শেষ — কেবল সইটা নিজের (ধাপ ১)
                AccountsSignature::FIXED_ASSET_REGISTER, AccountsSignature::FIXED_ASSET_OPENING => app(FixedAssetService::class)->finishRegistered($paper, $signed),
                // ⓘ বিক্রি, বাতিল বা হারানো — কোনটা, সেটা সইয়ের সারিতে (ধাপ ৩; পুরনো সারিতে নেই, তাই বিক্রি)
                AccountsSignature::FIXED_ASSET_DISPOSE => $paper->isInService()
                    ? app(FixedAssetService::class)->dispose($paper, (string) ($signed['amount'] ?? '0'),
                        isset($signed['into_account_id']) ? (int) $signed['into_account_id'] : null, $signed['on'] ?? null,
                        (string) ($signed['as'] ?? FixedAsset::DISPOSED), $signed['reason'] ?? null)
                    : null,
                default => null,
            };

            return;
        }

        // ⭐ সম্পদের ঘটনা — সংযোজন, মেরামত, পুনর্মূল্যায়ন, দাম পড়া (ধাপ ৩); সইয়ের অপেক্ষায় থাকলেই
        if ($paper instanceof AssetEvent) {
            if ($paper->isAwaiting()) {
                app(AssetEventService::class)->finish($paper, (array) ($approval->payload ?? []));
            }

            return;
        }

        // ⓘ দায়িত্ব হস্তান্তর — সইয়ের অপেক্ষায় থাকলেই বাক্স নতুন জনের (অডিট ম৮)
        if ($paper instanceof TillHandover) {
            if ($paper->isAwaiting()) {
                app(TillHandoverService::class)->finish($paper);
            }

            return;
        }

        // ⓘ সইয়ের অপেক্ষায় থাকলেই — পুরনো ধারার (গ্রহণে সই) কাগজ বা আগেই পাঠানো কাগজে কিছু হয় না
        if ($paper instanceof MoneyTransfer) {
            if ($paper->isAwaiting()) {
                app(MoneyTransferService::class)->finishSigned($paper);
            }

            return;
        }

        if ($paper instanceof InterCompanyTransfer) {
            app(InterCompanyService::class)->finishSigned($paper);

            return;
        }

        // ⓘ চেক যে অবস্থায় থামেছিল সেখানেই থাকলে — অন্য পথে আগেই পাশ বা ফেরত হলে কিছু হয় না
        if ($paper instanceof Cheque && in_array($paper->status, [Cheque::PENDING, Cheque::DEPOSITED, Cheque::CLEARED], true)) {
            match ($approval->action) {
                AccountsSignature::CHEQUE_CLEAR => $paper->status !== Cheque::CLEARED ? app(ChequeService::class)->clear($paper) : null,
                // ⓘ বাতিলের অনুরোধ হলে বাতিলই — ফেরত নয় ([[ChequeService::cancel()]])
                AccountsSignature::CHEQUE_BOUNCE => ($approval->payload['cancel'] ?? false)
                    ? app(ChequeService::class)->cancel($paper, (string) $approval->requested_reason)
                    : app(ChequeService::class)->bounce($paper, (string) $approval->requested_reason),
                default => null,
            };
        }
    }

    /** ⭐ ক্রেডিট নোট মালিকের ছাড়ের ছকে সই চায় (`sales`/`discount`) — শেষ সইয়ে নোটটা এখানেই পাকা হয় */
    private function isACreditNoteDiscount(ApprovalDecided $event): bool
    {
        if (($event->payload['module'] ?? null) !== NoteService::DISCOUNT_MODULE || ($event->payload['action'] ?? null) !== NoteService::DISCOUNT_ACTION) {
            return false;
        }

        $approval = Approval::query()->find((int) ($event->payload['approval_id'] ?? 0));
        $type = $approval === null ? '' : (Relation::getMorphedModel((string) $approval->approvable_type) ?? (string) $approval->approvable_type);

        return $type === Note::class;
    }
}
