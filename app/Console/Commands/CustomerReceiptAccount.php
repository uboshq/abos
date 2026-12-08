<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ⛔ লাইভ, ৪ ডিসেম্বর ২০২৬ — ফোনের বাগে ৮টা গ্রাহকের রসিদ (RCV-0665…0672) "কর্মীর অগ্রিম" (১১৩১) খাতে বসেছিল, গ্রাহকের প্রাপ্যে নয়;
 * তাই গ্রাহকের লেজারে ওঠেনি। বাগটা সার্ভারে বন্ধ ([[VoucherRequest]], ACustomersReceiptMissedTheirLedgerTest)।
 *
 * ⭐ মালিক, ৫ ডিসেম্বর: মুছবে না, নতুন করে লেখাবে না, নম্বর হারাবে না — ঠিক করে লেজারে দাও।
 * ⓘ তাই একই রসিদ, একই নম্বর, একই তারিখ: খাতার খোলা দাখিলা ভেতরে উল্টে একই দিনে আবার বসে — ভুল সারি গ্রাহকের প্রাপ্যে, গ্রাহকের
 * নামসহ ([[HandLoanParty]]-এর একই পথ)। উল্টো সারিগুলোতে পক্ষ নেই (ভুল দাখিলাতেও ছিল না), তাই গ্রাহকের লেজারে টাকাটা একবারই
 * ওঠে। ⛔ সিলমোহর করা পুরনো সারি বদলানো হয় না — খাতার তালা অটুট থাকে। রসিদের নিজের সারির খাতও প্রাপ্যে বদলায়, কারণসহ নিরীক্ষায়।
 *
 * ⚠️ কেবল নাম ধরে দেওয়া রসিদ (--docs), আর প্রতিটা যাচাই করে: রসিদ · পাকা · মাথায় গ্রাহক · অন্য পাশের খাত গ্রাহক রাখে না।
 */
class CustomerReceiptAccount extends Command
{
    protected $signature = 'abos:customer-receipt-account
        {--company= : কোম্পানির কোড}
        {--docs= : রসিদের নম্বর, কমা দিয়ে (যেমন RCV-0665,RCV-0666)}
        {--apply : সত্যিই ঠিক করে; না দিলে কেবল দেখায়}';

    protected $description = 'বাগে ভুল খাতে বসা গ্রাহকের রসিদ একই নম্বর-তারিখে গ্রাহকের প্রাপ্যে বসায় — মোছা বা নতুন রসিদ ছাড়া; শুকনো চালানো আগে';

    public function handle(PostingEngine $engine, AuditEngine $audit): int
    {
        $docs = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('docs')))));
        $company = Company::query()->where('code', (string) $this->option('company'))->first();

        if ($company === null || $docs === []) {
            $this->error('--company আর --docs দুইটাই লাগবে।');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $failed = 0;

        CompanyContext::forCompany($company->id, function () use ($docs, $apply, $engine, $audit, &$failed): void {
            $receivable = StandardChart::find(StandardChart::RECEIVABLE);

            if ($receivable === null || ! $receivable->takesParty('customer')) {
                $this->error('গ্রাহকের প্রাপ্য খাত (১১১০) পাওয়া যায়নি।');
                $failed++;

                return;
            }

            $total = '0';
            $fixed = 0;

            foreach ($docs as $no) {
                try {
                    $plan = $this->plan($no, $receivable);
                } catch (Throwable $e) {
                    $this->warn("  {$no}: বাদ — {$e->getMessage()}");
                    $failed++;

                    continue;
                }

                $total = bcadd($total, $plan['amount'], 4);
                $this->line(sprintf('  %s  %s  %s → %s  গ্রাহক #%d  %s',
                    $no, $plan['date'], $plan['wrong_codes'], $receivable->code, $plan['voucher']->party_id, bcadd($plan['amount'], '0', 2)));

                if (! $apply) {
                    continue;
                }

                try {
                    DB::transaction(fn () => $this->fix($engine, $audit, $plan, $receivable));
                    $fixed++;
                } catch (Throwable $e) {
                    $this->warn("  {$no}: ঠিক করা যায়নি — {$e->getMessage()}");
                    $failed++;
                }
            }

            $this->info(sprintf('%dটা রসিদ, মোট %s — %s', count($docs), bcadd($total, '0', 2), $apply ? "{$fixed}টা ঠিক করা হলো।" : 'শুকনো চালানো; ঠিক করতে --apply দিন।'));
        });

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{voucher: Voucher, type: string, date: string, entries: \Illuminate\Support\Collection<int, LedgerEntry>, wrong: list<int>, wrong_codes: string, amount: string} */
    private function plan(string $no, Account $receivable): array
    {
        $voucher = Voucher::query()->where('document_no', $no)->with('lines')->first();

        if ($voucher === null) {
            throw new \RuntimeException('রসিদটা নেই');
        }
        if ($voucher->type !== Voucher::RECEIPT || $voucher->status !== DocumentStatus::CONFIRMED) {
            throw new \RuntimeException('পাকা রসিদ নয়');
        }
        if ($voucher->party_type !== 'customer' || (int) $voucher->party_id <= 0) {
            throw new \RuntimeException('মাথায় গ্রাহক নেই');
        }

        $type = Voucher::SOURCE_TYPES[Voucher::RECEIPT];
        $lastReversal = LedgerEntry::query()->where('source_type', $type.':reversal')->where('source_id', $voucher->id)->max('id');
        $entries = LedgerEntry::query()
            ->where('source_type', $type)->where('source_id', $voucher->id)
            ->when($lastReversal !== null, fn ($q) => $q->where('id', '>', $lastReversal))
            ->orderBy('id')->get();

        if ($entries->isEmpty()) {
            throw new \RuntimeException('খাতায় দাখিলা নেই');
        }

        // ⓘ খাতায় বসা সারির খাত — দল-খাতে সারি বসে না, তাই `postable()` ফল বদলায় না; কেবল "দল কখনো বাছাই নয়"-এর পাহারা মানে
        $accounts = Account::query()->postable()->whereIn('id', $entries->pluck('account_id'))->get()->keyBy('id');
        $wrong = $entries->filter(function (LedgerEntry $e) use ($accounts): bool {
            $account = $accounts[$e->account_id] ?? null;

            return $account !== null && ! $account->isMoney() && ! $account->takesParty('customer') && $e->party_type === null;
        });

        if ($wrong->isEmpty()) {
            throw new \RuntimeException('ভুল খাতের সারি নেই — আগেই ঠিক আছে');
        }
        if ($entries->contains(fn (LedgerEntry $e) => (int) $e->account_id === (int) $receivable->id)) {
            throw new \RuntimeException('প্রাপ্যে আগে থেকেই সারি আছে — হাতে দেখতে হবে');
        }

        return [
            'voucher' => $voucher,
            'type' => $type,
            'date' => $entries->first()->trx_date->toDateString(),
            'entries' => $entries,
            'wrong' => $wrong->pluck('account_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
            'wrong_codes' => $wrong->map(fn (LedgerEntry $e) => (string) $accounts[$e->account_id]->code)->unique()->implode(','),
            'amount' => (string) $wrong->sum(fn (LedgerEntry $e) => bcadd((string) $e->debit, (string) $e->credit, 4)),
        ];
    }

    /** @param  array<string, mixed>  $plan */
    private function fix(PostingEngine $engine, AuditEngine $audit, array $plan, Account $receivable): void
    {
        /** @var Voucher $voucher */
        $voucher = $plan['voucher'];
        $reason = __('accounts::message.customer_receipt_account_fixed');
        $wrong = $plan['wrong'];

        $engine->reverse($plan['type'], (int) $voucher->id, $plan['date'], $reason, null, $voucher->document_no);

        $engine->post($plan['type'], (int) $voucher->id, $plan['date'], $plan['entries']->map(fn (LedgerEntry $e) => [
            'account_id' => in_array((int) $e->account_id, $wrong, true) ? (int) $receivable->id : (int) $e->account_id,
            'debit' => (string) $e->debit,
            'credit' => (string) $e->credit,
            'party_type' => in_array((int) $e->account_id, $wrong, true) ? 'customer' : $e->party_type,
            'party_id' => in_array((int) $e->account_id, $wrong, true) ? (int) $voucher->party_id : $e->party_id,
            'cost_center_id' => $e->cost_center_id,
            'narration' => $e->narration,
            'source_line_id' => $e->source_line_id,
            'branch_id' => $e->branch_id,
        ])->values()->all(), $voucher->document_no);

        // ⓘ রসিদের নিজের সারিও — পাতা আর ছাপায় যা দেখায়, খাতাতেও তাই
        foreach ($voucher->lines as $line) {
            if (in_array((int) $line->account_id, $wrong, true)) {
                $line->forceFill(['account_id' => $receivable->id])->save();
            }
        }

        $audit->recordAction($voucher, AuditTrail::UPDATED, $reason);
    }
}
