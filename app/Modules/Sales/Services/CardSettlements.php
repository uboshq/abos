<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CardSettlement;
use App\Modules\Sales\Models\CardSettlementLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কার্ড ও MFS-এর টাকা clearing থেকে ব্যাংকে — settlement মিলিয়ে, ব্যাংক-নিয়ন্ত্রকের সইয়ে (মালিকের বিকল্প খ, 13 Dec 2026)।
 *
 * ── যা হয় ─────────────────────────────────────────────────────────────
 * ১. কাউন্টারের কার্ড বা MFS রসিদ বসে পদ্ধতির clearing খাতে ([[CardClearing]])। সেগুলোর তালিকা: [[waitingReceipts()]]।
 * ২. ব্যাংক যেদিন settlement পাঠায়, সেদিনের রসিদগুলো এক কাগজে (CST) — মোট, ব্যাংকের কাটা ফি, নিট ([[submit()]])।
 * ৩. কাগজ যায় অনুমোদনে (`sales.card_settlement`) — শেষ সইয়ে খাতায় ([[applySigned()]]):
 *      Dr পদ্ধতির খাত (ব্যাংক বা MFS) নিট + Dr ফি (ব্যাংক ৫২১০ · MFS ৫২১১) / Cr clearing মোট।
 *    "না" পড়লে খাতায় কিছু নয়, আর রসিদগুলো আবার মুক্ত — পরের কাগজে যেতে পারে।
 * ⓘ সইয়ের ছক বন্ধ থাকলে (কোম্পানির নিজের সুইচ) জমার মুহূর্তেই বসে — সই বন্ধ মানে সই ছাড়া, যেমন বাকি সব কাগজে।
 *   ⛔ নিজে থেকে অনুমোদন (auto-approval) নেই।
 * ⛔ একটা রসিদ একটাই চলতি কাগজে — দুই কাগজে গেলে একই টাকা দুইবার ব্যাংকে উঠত।
 */
final class CardSettlements
{
    public const MODULE = 'sales';

    public const ACTION = 'card_settlement';

    /** ⓘ এক কাগজে সর্বোচ্চ রসিদ — ব্যাংকের এক দিনের settlement এর ভেতরেই থাকে */
    public const MAX_LINES = 1000;

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly NumberSeriesEngine $numbers,
        private readonly VoucherService $vouchers,
    ) {}

    /** এই পদ্ধতির clearing খাত — এখনো কোনো রসিদ না বসলে null */
    public function clearingOf(PaymentMethod $method): ?Account
    {
        return Account::query()->postable()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$method->id)->first();
    }

    /**
     * clearing-এ বসা, এখনো কোনো চলতি কাগজে না-ওঠা কাউন্টার-রসিদ — পুরনো আগে।
     *
     * @return Collection<int, array{receipt: Voucher, amount: string}>
     */
    public function waitingReceipts(PaymentMethod $method): Collection
    {
        $clearing = $this->clearingOf($method);

        if ($clearing === null) {
            return collect();
        }

        $held = CardSettlementLine::query()
            ->whereHas('settlement', fn ($q) => $q->whereIn('status', CardSettlement::HOLDS_ITS_RECEIPTS))
            ->select('receipt_id');

        return Voucher::query()
            ->where('status', DocumentStatus::CONFIRMED)
            ->where('origin', Voucher::ORIGIN_COUNTER)
            ->whereNotIn('id', $held)
            ->whereHas('lines', fn ($q) => $q->where('account_id', $clearing->id)->where('debit', '>', 0))
            ->with(['lines', 'creator'])
            ->orderBy('trx_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Voucher $v) => ['receipt' => $v, 'amount' => $this->clearingAmount($v, (int) $clearing->id)])
            ->values();
    }

    /**
     * ⭐ clearing থেকে বেরোনো, এখনো কোনো চলতি কাগজে না-ওঠা ফেরত (অনলাইনের টাকা ফেরত — [[OnlinePayments::bookRefund()]]) — পুরনো আগে।
     * ⓘ গেটওয়ে ফেরতটা settlement থেকে কেটে রাখে, তাই কাগজে "এই দিনের ফেরত" হয়ে নিট কমায় (CO-র সিদ্ধান্ত ক, 17 Dec 2026)।
     *
     * @return Collection<int, array{receipt: Voucher, amount: string}>
     */
    public function waitingRefunds(PaymentMethod $method): Collection
    {
        $clearing = $this->clearingOf($method);

        if ($clearing === null) {
            return collect();
        }

        $held = CardSettlementLine::query()
            ->whereHas('settlement', fn ($q) => $q->whereIn('status', CardSettlement::HOLDS_ITS_RECEIPTS))
            ->select('receipt_id');

        return Voucher::query()
            ->where('status', DocumentStatus::CONFIRMED)
            ->where('origin', Voucher::ORIGIN_COUNTER)
            ->where('type', Voucher::PAYMENT)
            ->whereNotIn('id', $held)
            ->whereHas('lines', fn ($q) => $q->where('account_id', $clearing->id)->where('credit', '>', 0))
            ->with(['lines', 'creator'])
            ->orderBy('trx_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Voucher $v) => ['receipt' => $v, 'amount' => $v->lines
                ->filter(fn ($l) => (int) $l->account_id === (int) $clearing->id)
                ->reduce(fn (string $sum, $l) => bcadd($sum, (string) $l->credit, 4), '0')])
            ->values();
    }

    /**
     * ব্যাংকের (বা MFS-এর) settlement লাইনের সাথে অপেক্ষার রসিদ মেলানো — স্লিপের কোড (approval code / RRN / TrxID) আর টাকা ধরে।
     *
     * ⓘ কোড মেলে বড়-ছোট হাতের অক্ষর আর ফাঁকা বাদে; একটা রসিদ একটাই লাইনে।
     * ⓘ ফল: `matched` (কোড ও টাকা দুটোই মিলেছে — এগুলোই [[submit()]]-এ যায়), `amount_differs` (কোড মিলেছে, টাকা নয় — মানুষ দেখবেন),
     *   `bank_only` (ব্যাংকের লাইন, কাউন্টারে এমন রসিদ নেই), `not_in_bank` (কাউন্টারের রসিদ, ব্যাংকে নেই — [[notFoundByCashier()]])।
     * ⛔ টাকা না মিললে কখনো "মিলেছে" নয় — নইলে কম আসা টাকাও clearing থেকে পুরোটা নেমে যেত।
     *
     * @param  list<array{reference?: mixed, amount?: mixed, date?: mixed}>  $bankLines
     * @return array{matched: list<array{receipt: Voucher, amount: string, line: int}>, amount_differs: list<array{receipt: Voucher, amount: string, line: int, bank_amount: string}>, bank_only: list<int>, not_in_bank: list<array{receipt: Voucher, amount: string}>}
     */
    public function match(PaymentMethod $method, array $bankLines): array
    {
        $byCode = [];

        foreach ($this->waitingReceipts($method) as $row) {
            $code = self::code($row['receipt']->instrument_no);

            if ($code !== '') {
                $byCode[$code][] = $row;
            }
        }

        $used = [];
        $out = ['matched' => [], 'amount_differs' => [], 'bank_only' => [], 'not_in_bank' => []];

        foreach ($bankLines as $i => $line) {
            $code = self::code($line['reference'] ?? null);
            $amount = trim(str_replace(',', '', (string) ($line['amount'] ?? '')));
            $candidates = array_values(array_filter($byCode[$code] ?? [], fn (array $r) => ! isset($used[(int) $r['receipt']->id])));

            if ($code === '' || $candidates === []) {
                $out['bank_only'][] = $i;

                continue;
            }

            $exact = null;
            foreach ($candidates as $r) {
                if (is_numeric($amount) && bccomp($r['amount'], $amount, 4) === 0) {
                    $exact = $r;
                    break;
                }
            }

            if ($exact !== null) {
                $used[(int) $exact['receipt']->id] = true;
                $out['matched'][] = $exact + ['line' => $i];
            } else {
                $used[(int) $candidates[0]['receipt']->id] = true;
                $out['amount_differs'][] = $candidates[0] + ['line' => $i, 'bank_amount' => $amount];
            }
        }

        foreach ($byCode as $rows) {
            foreach ($rows as $r) {
                if (! isset($used[(int) $r['receipt']->id])) {
                    $out['not_in_bank'][] = $r;
                }
            }
        }

        // ⓘ কোড ছাড়া রসিদ কখনো মেলে না — সেগুলোও "ব্যাংকে নেই"-র তালিকায়, যাতে কেউ চোখ এড়িয়ে না যায়
        foreach ($this->waitingReceipts($method) as $r) {
            if (self::code($r['receipt']->instrument_no) === '') {
                $out['not_in_bank'][] = $r;
            }
        }

        return $out;
    }

    /**
     * কাউন্টারের কার্ড বা MFS রসিদ, এতদিন পরেও clearing-এ — ক্যাশিয়ারের নাম ধরে (মালিক ও Nexus CO, 12 Dec 2026: "পরের দিন
     *   ক্যাশিয়ারের নামে")।
     *
     * ⓘ হাতে টাইপ করা স্লিপ-কোড যার কোনো ব্যাংক-লাইন নেই, ঠিক এখানেই ধরা পড়ে। পর্দা পরে — নমুনা আর মালিকের ok-এর পরে।
     *
     * @return list<array{cashier_id: int, cashier: string, count: int, total: string, receipts: list<array{receipt: Voucher, amount: string}>}>
     */
    public function notFoundByCashier(PaymentMethod $method, int $olderThanDays = 1): array
    {
        $cutoff = today()->subDays(max(0, $olderThanDays))->toDateString();
        $groups = [];

        foreach ($this->waitingReceipts($method) as $r) {
            if (Carbon::parse($r['receipt']->trx_date)->toDateString() > $cutoff) {
                continue;
            }

            $id = (int) $r['receipt']->created_by;
            $groups[$id] ??= ['cashier_id' => $id, 'cashier' => (string) ($r['receipt']->creator->name ?? ''), 'count' => 0, 'total' => '0', 'receipts' => []];
            $groups[$id]['count']++;
            $groups[$id]['total'] = bcadd($groups[$id]['total'], $r['amount'], 4);
            $groups[$id]['receipts'][] = $r;
        }

        usort($groups, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 4) ?: strcmp($a['cashier'], $b['cashier']));

        return $groups;
    }

    /** ⓘ "কে অনুমোদন দেবেন" — পাতার জন্য; ছক বন্ধ থাকলে null */
    public function signer(?string $amount = null): ?string
    {
        return $this->approvals->firstSigner(self::MODULE, self::ACTION, $amount, class_basename(CardSettlement::class))['who'] ?? null;
    }

    /**
     * কাগজ তোলা — এক পদ্ধতির কয়েকটা রসিদ, ব্যাংকের তারিখ, কাটা ফি।
     *
     * @param  list<int|string>  $receiptIds
     */
    public function submit(
        PaymentMethod $method,
        array $receiptIds,
        string $fee,
        string $bankDate,
        ?string $bankReference,
        User $by,
        array $refundIds = [],
    ): CardSettlement {
        $clearing = $this->clearingOf($method);
        $money = Account::query()->find((int) $method->account_id);

        if ($clearing === null || $money === null || ! app(CardClearing::class)->settlesLater($method)) {
            throw ValidationException::withMessages(['payment_method_id' => __('sales::card_settlement.not_a_clearing_method')]);
        }

        $ids = array_values(array_unique(array_map('intval', $receiptIds)));

        if ($ids === [] || count($ids) > self::MAX_LINES) {
            throw ValidationException::withMessages(['receipts' => __('sales::card_settlement.lines', ['max' => self::MAX_LINES])]);
        }

        $fee = trim(str_replace(',', '', $fee));
        $fee = $fee === '' ? '0' : $fee;

        if (! is_numeric($fee) || bccomp($fee, '0', 4) < 0) {
            throw ValidationException::withMessages(['fee' => __('sales::card_settlement.bad_fee')]);
        }

        $refundIds = array_values(array_unique(array_map('intval', $refundIds)));
        $date = $this->dateOf($bankDate);
        $flowOn = $this->approvals->requires(self::MODULE, self::ACTION, null, class_basename(CardSettlement::class));

        return DB::transaction(function () use ($method, $clearing, $money, $ids, $fee, $date, $bankReference, $by, $flowOn, $refundIds) {
            // ⛔ তালা — একই রসিদ (বা ফেরত) একই মুহূর্তে দুই কাগজে না যায়
            Voucher::query()->whereKey([...$ids, ...$refundIds])->lockForUpdate()->get();

            $waiting = $this->waitingReceipts($method)->keyBy(fn (array $r) => (int) $r['receipt']->id);
            $missing = array_values(array_diff($ids, $waiting->keys()->all()));

            if ($missing !== []) {
                throw ValidationException::withMessages(['receipts' => __('sales::card_settlement.receipt_not_waiting', [
                    'count' => count($missing),
                ])]);
            }

            $rows = collect($ids)->map(fn (int $id) => $waiting->get($id));
            $gross = $rows->reduce(fn (string $sum, array $r) => bcadd($sum, $r['amount'], 4), '0');

            // ⭐ এই দিনের ফেরত — গেটওয়ে কেটে রেখেছে; কেবল অপেক্ষার ফেরত, নইলে কিছুই নয়
            $waitingRefunds = $this->waitingRefunds($method)->keyBy(fn (array $r) => (int) $r['receipt']->id);

            if (array_diff($refundIds, $waitingRefunds->keys()->all()) !== []) {
                throw ValidationException::withMessages(['refunds' => __('sales::card_settlement.refund_not_waiting')]);
            }

            $refundRows = collect($refundIds)->map(fn (int $id) => $waitingRefunds->get($id));
            $refunds = $refundRows->reduce(fn (string $sum, array $r) => bcadd($sum, $r['amount'], 4), '0');
            $latest = $rows->max(fn (array $r) => Carbon::parse($r['receipt']->trx_date)->toDateString());

            if ($date->toDateString() < (string) $latest) {
                throw ValidationException::withMessages(['bank_date' => __('sales::card_settlement.bank_date_before_sale')]);
            }

            if (bccomp(bcadd($fee, $refunds, 4), $gross, 4) >= 0) {
                throw ValidationException::withMessages(['fee' => __('sales::card_settlement.fee_eats_all')]);
            }

            $doc = CardSettlement::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $this->numbers->next(CardSettlement::DOC_TYPE),
                'payment_method_id' => $method->id,
                'clearing_account_id' => $clearing->id,
                'money_account_id' => $money->id,
                'fee_account_id' => $this->vouchers->chargeAccountFor($money)->id,
                'bank_date' => $date->toDateString(),
                'bank_reference' => filled($bankReference) ? mb_substr(trim((string) $bankReference), 0, 80) : null,
                'gross' => $gross,
                'refunds' => $refunds,
                'fee' => bcadd($fee, '0', 4),
                'net' => bcsub(bcsub($gross, $refunds, 4), $fee, 4),
                'lines_count' => count($ids) + count($refundIds),
                'status' => CardSettlement::PENDING,
                'requested_by' => $by->id,
            ]);

            foreach ($rows as $r) {
                $doc->lines()->create([
                    'company_id' => $doc->company_id,
                    'receipt_id' => $r['receipt']->id,
                    'kind' => CardSettlementLine::RECEIPT,
                    'amount' => $r['amount'],
                    'reference' => $r['receipt']->instrument_no,
                ]);
            }

            foreach ($refundRows as $r) {
                $doc->lines()->create([
                    'company_id' => $doc->company_id,
                    'receipt_id' => $r['receipt']->id,
                    'kind' => CardSettlementLine::REFUND,
                    'amount' => $r['amount'],
                    'reference' => $r['receipt']->instrument_no,
                ]);
            }

            if (! $flowOn) {
                $this->post($doc);

                return $doc->fresh(['lines']);
            }

            $approval = $this->approvals->request(
                document: $doc,
                module: self::MODULE,
                action: self::ACTION,
                amount: $gross,
                reason: __('sales::card_settlement.approval_word', [
                    'no' => $doc->document_no, 'method' => $method->name(), 'n' => count($ids), 'net' => Money::format((string) $doc->net),
                ]),
                userId: $by->id,
            );

            if ($approval === null) {
                // ⓘ ছক এইমাত্র বন্ধ হলো — সই ছাড়াই বসে, ছক বন্ধের নিয়মে
                $this->post($doc);
            } else {
                $doc->forceFill(['approval_id' => $approval->id])->save();
            }

            return $doc->fresh(['lines']);
        });
    }

    /** ⓘ শেষ সই বা "না" পড়লে ([[ApplyTheSignedCardSettlement]]) */
    public function applySigned(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $doc = CardSettlement::query()->withoutGlobalScopes()
                ->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)
                ->lockForUpdate()
                ->first();

            if ($doc === null || $doc->status !== CardSettlement::PENDING) {
                return;
            }

            if ($approval->status === Approval::REJECTED) {
                $doc->forceFill(['status' => CardSettlement::REJECTED, 'decided_at' => now()])->save();

                return;
            }

            if ($approval->status !== Approval::APPROVED) {
                return;
            }

            $this->post($doc);
            $approval->markUsed();
        });
    }

    /**
     * খাতায় বসানো — clearing থেকে ব্যাংকে (বা MFS-এ) নিট, ফি খরচে; একটা কনট্রা ভাউচার, ব্যবস্থার নিজের পোস্ট।
     */
    private function post(CardSettlement $doc): void
    {
        $narration = __('sales::card_settlement.narration', ['no' => $doc->document_no]);

        $voucher = $this->vouchers->create(
            [
                'type' => Voucher::CONTRA,
                'trx_date' => $doc->bank_date->toDateString(),
                'branch_id' => $doc->branch_id,
                'instrument_no' => $doc->bank_reference,
                'narration' => $narration,
            ],
            $this->vouchers->twoLineEntry(
                Voucher::CONTRA,
                (int) $doc->clearing_account_id,
                (int) $doc->money_account_id,
                // ⓘ clearing থেকে নামে রসিদ − ফেরত (ফেরত আগেই clearing থেকে বেরিয়েছে) — খাত শূন্যে মেলে
                bcsub((string) $doc->gross, (string) $doc->refunds, 4),
                $narration,
                bccomp((string) $doc->fee, '0', 4) > 0 ? (string) $doc->fee : null,
            ),
        );

        $voucher = $this->vouchers->post($voucher);

        $doc->forceFill([
            'status' => CardSettlement::POSTED,
            'voucher_id' => $voucher->id,
            'decided_at' => now(),
            'posted_at' => now(),
        ])->save();
    }

    /** রসিদের clearing-এ বসা অঙ্ক — ঐ খাতের ডেবিট সারিগুলোর যোগ */
    private function clearingAmount(Voucher $receipt, int $clearingId): string
    {
        return $receipt->lines
            ->filter(fn ($l) => (int) $l->account_id === $clearingId)
            ->reduce(fn (string $sum, $l) => bcadd($sum, (string) $l->debit, 4), '0');
    }

    /** স্লিপের কোড মেলানোর রূপ — বড় হাতের অক্ষর, ফাঁকা আর ড্যাশ বাদে ("apr 1188-22" = "APR118822") */
    private static function code(mixed $value): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/u', '', trim((string) $value)));
    }

    private function dateOf(string $value): Carbon
    {
        try {
            $date = Carbon::parse(trim($value))->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['bank_date' => __('sales::card_settlement.bad_date')]);
        }

        if ($date->isAfter(today())) {
            throw ValidationException::withMessages(['bank_date' => __('sales::card_settlement.bank_date_in_future')]);
        }

        return $date;
    }
}
