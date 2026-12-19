<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Academy;

use App\Core\Engines\Enrolment\Contracts\EnrolmentStore;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Academy\Attendance;
use App\Modules\Beauty\Models\Academy\Batch;
use App\Modules\Beauty\Models\Academy\Enrolment;
use App\Modules\Beauty\Models\Academy\EnrolmentDue;
use App\Modules\Beauty\Models\Academy\EnrolmentPayment;
use App\Core\Engines\Commission\CommissionEngine;
use App\Modules\MasterData\Models\Tax;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি একাডেমি — ভর্তি ইঞ্জিনের ডাটা-দরজা ([[EnrolmentEngine]]): bw_batches, bw_enrolments, কিস্তি, আদায়, হাজিরা।
 *   আদায় = আদায়ের ভাউচার: ডেবিট টাকার খাত / ক্রেডিট ২১৬১ আগাম কোর্স ফি (ব্যাচ শেষ হলে ৪৩৮০ আয়ে); শেষের পরে সরাসরি ৪৩৮০।
 */
final class BeautyEnrolmentStore implements EnrolmentStore
{
    public function batch(int $batchId): ?array
    {
        $b = Batch::query()->with('course')->lockForUpdate()->find($batchId);
        if ($b === null || $b->course === null) {
            return null;
        }

        // ⓘ ভ্যাট দামের বাইরে হলে ছাত্রের দেওয়ার ফি = ফি + ভ্যাট (কোর্সের ভ্যাটের হার, সেবার মতো; না থাকলে ভ্যাট নেই — CO ১৯ ডিসেম্বর)
        $tax = $this->tax($b->course->vat_rate_id);
        $fee = bcadd((string) $b->course->fee, '0', 4);
        if ($tax !== null && ! $tax->is_inclusive) {
            $fee = bcadd($fee, $tax->amountOn($fee), 4);
        }

        return ['fee' => $fee, 'installments' => (int) $b->course->installments, 'min_attendance' => (string) $b->course->min_attendance,
            'capacity' => (int) $b->capacity, 'state' => (string) $b->state, 'starts_on' => $b->starts_on->toDateString(), 'ends_on' => $b->ends_on?->toDateString(),
            'active' => Enrolment::query()->where('batch_id', $b->id)->where('state', '!=', 'dropped')->count()];
    }

    public function isEnrolled(int $batchId, int $studentId): bool
    {
        return Enrolment::query()->where('batch_id', $batchId)->where('student_id', $studentId)->exists();
    }

    public function createEnrolment(int $batchId, int $studentId, string $fee, string $discount, array $dues, ?int $by): int
    {
        $e = Enrolment::query()->create(['batch_id' => $batchId, 'student_id' => $studentId, 'fee' => $fee, 'discount' => $discount, 'state' => 'active', 'created_by' => $by]);
        foreach ($dues as $d) {
            EnrolmentDue::query()->create(['enrolment_id' => $e->id, 'seq' => $d['seq'], 'due_on' => $d['due_on'], 'amount' => $d['amount'], 'paid' => '0']);
        }

        return (int) $e->id;
    }

    public function enrolment(int $enrolmentId): ?array
    {
        $e = Enrolment::query()->lockForUpdate()->find($enrolmentId);
        if ($e === null) {
            return null;
        }

        return ['batch_id' => (int) $e->batch_id, 'state' => (string) $e->state, 'net' => bcsub((string) $e->fee, (string) $e->discount, 4),
            'paid' => bcadd((string) EnrolmentPayment::query()->where('enrolment_id', $e->id)->sum('amount'), '0', 4), 'certificate_no' => $e->certificate_no];
    }

    public function takePayment(int $enrolmentId, string $amount, int $moneyAccountId, bool $toIncome, ?int $by, ?string $key = null): string
    {
        $vouchers = app(VoucherService::class);
        if (! $vouchers->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::academy.v.money_account')]);
        }
        $e = Enrolment::query()->with(['student', 'batch.course'])->findOrFail($enrolmentId);
        $narration = __('beauty::academy.payment_narration', ['student' => (string) $e->student?->name, 'batch' => (string) $e->batch?->name]);
        $head = StandardChart::accountFor($toIncome ? StandardChart::COURSE_FEES : StandardChart::COURSE_FEES_ADVANCE);
        // ⓘ ভ্যাট আদায়ের দিনে (টাকা আগে এলে করের দিন সেটাই): আদায়ের ভেতরের ভ্যাট = আদায় × হার ÷ (১০০ + হার)
        [$vat, $vatAccount] = $this->vatIn($e->batch?->course?->vat_rate_id, $amount);
        $line = fn (int $account, string $debit, string $credit): array => ['account_id' => $account, 'debit' => $debit, 'credit' => $credit, 'narration' => $narration];
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::RECEIPT, 'trx_date' => CarbonImmutable::today()->toDateString(),
            'branch_id' => (int) ($e->batch?->branch_id ?? CompanyContext::branchId()), 'narration' => $narration], array_values(array_filter([
                $line($moneyAccountId, $amount, '0'),
                $line((int) $head->id, '0', bcsub($amount, $vat, 4)),
                bccomp($vat, '0', 4) > 0 ? $line($vatAccount, '0', $vat) : null,
            ]))));
        EnrolmentPayment::query()->create(['enrolment_id' => $enrolmentId, 'amount' => $amount, 'vat' => $vat, 'paid_on' => CarbonImmutable::today()->toDateString(),
            'voucher_id' => $voucher->id, 'booked_to' => $toIncome ? 'income' : 'advance', 'created_by' => $by, 'idempotency_key' => $key,
            'vat_account_id' => bccomp($vat, '0', 4) > 0 ? $vatAccount : null]);
        // ⓘ কিস্তিতে পুরনো থেকে
        $left = $amount;
        foreach (EnrolmentDue::query()->where('enrolment_id', $enrolmentId)->orderBy('seq')->lockForUpdate()->get() as $due) {
            $open = bcsub((string) $due->amount, (string) $due->paid, 4);
            if (bccomp($left, '0', 4) <= 0 || bccomp($open, '0', 4) <= 0) {
                continue;
            }
            $take = bccomp($left, $open, 4) < 0 ? $left : $open;
            $due->update(['paid' => bcadd((string) $due->paid, $take, 4)]);
            $left = bcsub($left, $take, 4);
        }

        return 'voucher:'.$voucher->id;
    }

    public function paymentByKey(int $enrolmentId, string $key): ?string
    {
        $row = EnrolmentPayment::query()->where('enrolment_id', $enrolmentId)->where('idempotency_key', $key)->first(['voucher_id', 'recognized_ref']);
        if ($row === null) {
            return null;
        }

        return $row->voucher_id !== null ? 'voucher:'.$row->voucher_id : (string) ($row->recognized_ref ?? 'done');
    }

    public function refundable(int $enrolmentId): array
    {
        $rows = EnrolmentPayment::query()->where('enrolment_id', $enrolmentId)->whereIn('booked_to', ['advance', 'refund'])->whereNull('recognized_ref')->get(['amount', 'vat']);

        return ['gross' => $rows->reduce(fn (string $s, EnrolmentPayment $r): string => bcadd($s, (string) $r->amount, 4), '0.0000'),
            'vat' => $rows->reduce(fn (string $s, EnrolmentPayment $r): string => bcadd($s, (string) $r->vat, 4), '0.0000')];
    }

    public function refund(int $enrolmentId, string $amount, string $vat, int $moneyAccountId, ?int $by, ?string $key, string $date): string
    {
        $vouchers = app(VoucherService::class);
        if (! $vouchers->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::academy.v.money_account')]);
        }
        $e = Enrolment::query()->with(['student', 'batch.course'])->findOrFail($enrolmentId);
        $narration = __('beauty::academy.refund_narration', ['student' => (string) $e->student?->name, 'batch' => (string) $e->batch?->name]);
        $shares = $this->vatShares($enrolmentId, $vat, $e);
        $line = fn (int $account, string $debit, string $credit): array => ['account_id' => $account, 'debit' => $debit, 'credit' => $credit, 'narration' => $narration];
        // ⓘ ডেবিট ২১৬১ (নিট) + ভ্যাট (আদায়ের দিনে যে খাতে বসেছিল, সেখান থেকেই) / ক্রেডিট টাকার খাত
        // ⓘ মূসক ৬.৭ (ক্রেডিট নোট) নয় — ছাত্র গ্রাহক-পক্ষ নয় আর আদায় বিল নয়; কেবল লেজার (CO-কে জানানো, মালিকের সিদ্ধান্তে)
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::PAYMENT, 'trx_date' => $date,
            'branch_id' => (int) ($e->batch?->branch_id ?? CompanyContext::branchId()), 'narration' => $narration], [
                $line((int) StandardChart::accountFor(StandardChart::COURSE_FEES_ADVANCE)->id, bcsub($amount, $vat, 4), '0'),
                ...array_map(fn (array $s): array => $line($s['account'], $s['vat'], '0'), $shares),
                $line($moneyAccountId, '0', $amount),
            ]));
        $first = $shares[0] ?? null;
        EnrolmentPayment::query()->create(['enrolment_id' => $enrolmentId, 'amount' => bcmul('-1', $amount, 4), 'vat' => bcmul('-1', $first['vat'] ?? '0', 4),
            'vat_account_id' => $first['account'] ?? null, 'paid_on' => $date, 'voucher_id' => $voucher->id, 'booked_to' => 'refund', 'created_by' => $by, 'idempotency_key' => $key]);
        // ⓘ ভ্যাট একাধিক খাতে থাকলে বাকি খাতের ভাগ আলাদা সারিতে (টাকা ০) — খাত ধরে ধরে বাকিটা সবসময় ঠিক থাকে
        foreach (array_slice($shares, 1) as $s) {
            EnrolmentPayment::query()->create(['enrolment_id' => $enrolmentId, 'amount' => '0', 'vat' => bcmul('-1', $s['vat'], 4), 'vat_account_id' => $s['account'],
                'paid_on' => $date, 'voucher_id' => $voucher->id, 'booked_to' => 'refund', 'created_by' => $by]);
        }

        return 'voucher:'.$voucher->id;
    }

    /**
     * ফেরতের ভ্যাট খাত ধরে ভাগ — আদায়ের সারিতে লেখা খাতে যত ভ্যাট এখনো ধরা, সেই অনুপাতে (বড় খাত আগে, শেষ খাতে বাকিটুকু)।
     * ⓘ পুরোনো সারিতে খাত লেখা নেই — তখন কোর্সের এখনকার করের খাত।
     *
     * @return list<array{account: int, vat: string}>
     */
    private function vatShares(int $enrolmentId, string $vat, Enrolment $e): array
    {
        if (bccomp($vat, '0', 4) <= 0) {
            return [];
        }
        [, $fallback] = $this->vatIn($e->batch?->course?->vat_rate_id, '0');
        $held = [];
        foreach (EnrolmentPayment::query()->where('enrolment_id', $enrolmentId)->whereIn('booked_to', ['advance', 'refund'])->whereNull('recognized_ref')->get(['vat', 'vat_account_id']) as $r) {
            $account = (int) ($r->vat_account_id ?? $fallback);
            $held[$account] = bcadd($held[$account] ?? '0', (string) $r->vat, 4);
        }
        $held = array_filter($held, fn (string $v): bool => bccomp($v, '0', 4) > 0);
        if ($held === []) {
            return [['account' => $fallback, 'vat' => bcadd($vat, '0', 4)]];
        }
        uasort($held, fn (string $a, string $b): int => bccomp($b, $a, 4));
        $total = array_reduce($held, fn (string $s, string $v): string => bcadd($s, $v, 4), '0');
        $out = [];
        $left = bcadd($vat, '0', 4);
        $last = array_key_last($held);
        foreach ($held as $account => $h) {
            $share = $account === $last ? $left : bcadd(CommissionEngine::round2(bcdiv(bcmul($vat, $h, 8), $total, 8)), '0', 4);
            $share = bccomp($share, $left, 4) > 0 ? $left : $share;
            $left = bcsub($left, $share, 4);
            if (bccomp($share, '0', 4) > 0) {
                $out[] = ['account' => (int) $account, 'vat' => $share];
            }
        }

        return $out;
    }

    public function forfeit(int $enrolmentId, string $date, ?int $by, ?string $key = null): string
    {
        $rows = EnrolmentPayment::query()->where('enrolment_id', $enrolmentId)->whereIn('booked_to', ['advance', 'refund'])->whereNull('recognized_ref')->lockForUpdate()->get();
        $net = $rows->reduce(fn (string $s, EnrolmentPayment $r): string => bcadd($s, bcsub((string) $r->amount, (string) $r->vat, 4), 4), '0.0000');
        $e = Enrolment::query()->with(['student', 'batch'])->findOrFail($enrolmentId);
        $ref = 'forfeit';
        if (bccomp($net, '0', 4) > 0) {
            $narration = __('beauty::academy.forfeit_narration', ['student' => (string) $e->student?->name, 'batch' => (string) $e->batch?->name]);
            $vouchers = app(VoucherService::class);
            $voucher = $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date, 'branch_id' => (int) ($e->batch?->branch_id ?? CompanyContext::branchId()), 'narration' => $narration], [
                ['account_id' => (int) StandardChart::accountFor(StandardChart::COURSE_FEES_ADVANCE)->id, 'debit' => $net, 'credit' => '0', 'narration' => $narration],
                ['account_id' => (int) StandardChart::accountFor(StandardChart::COURSE_FEES)->id, 'debit' => '0', 'credit' => $net, 'narration' => $narration],
            ]));
            $ref = 'journal:'.$voucher->id;
        }
        EnrolmentPayment::query()->whereKey($rows->pluck('id'))->update(['recognized_ref' => $ref]);
        // ⓘ বাজেয়াপ্তের নিজের সারি (টাকা ০) — চাবি রাখে, যাতে দুবার চাপা একবারই হয়
        EnrolmentPayment::query()->create(['enrolment_id' => $enrolmentId, 'amount' => '0', 'vat' => '0', 'paid_on' => $date,
            'voucher_id' => str_starts_with($ref, 'journal:') ? (int) substr($ref, 8) : null, 'booked_to' => 'forfeit', 'recognized_ref' => $ref,
            'created_by' => $by, 'idempotency_key' => $key]);

        return $net;
    }

    private function tax(mixed $taxId): ?Tax
    {
        $tax = $taxId !== null ? Tax::query()->find((int) $taxId) : null;

        return $tax !== null && bccomp((string) $tax->rate, '0', 4) > 0 ? $tax : null;
    }

    /** @return array{0: string, 1: int} আদায়ের ভেতরের ভ্যাট (দুই ঘরে গোল) আর ভ্যাটের খাত */
    private function vatIn(mixed $taxId, string $amount): array
    {
        $tax = $this->tax($taxId);
        $account = $tax?->account_id !== null ? (int) $tax->account_id : (int) StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id;
        if ($tax === null) {
            return ['0.0000', $account];
        }
        $vat = CommissionEngine::round2(bcdiv(bcmul($amount, (string) $tax->rate, 8), bcadd('100', (string) $tax->rate, 8), 8));

        return [bcadd($vat, '0', 4), $account];
    }

    public function activeEnrolments(int $batchId): array
    {
        return Enrolment::query()->where('batch_id', $batchId)->where('state', 'active')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function saveAttendance(int $enrolmentId, string $date, bool $present): void
    {
        $row = Attendance::query()->where('enrolment_id', $enrolmentId)->whereDate('date', $date)->first();
        $row === null
            ? Attendance::query()->create(['enrolment_id' => $enrolmentId, 'date' => $date, 'present' => $present])
            : $row->update(['present' => $present]);
    }

    public function attendance(int $enrolmentId): array
    {
        $rows = Attendance::query()->where('enrolment_id', $enrolmentId)->get(['present']);

        return ['present' => $rows->where('present', true)->count(), 'days' => $rows->count()];
    }

    public function certify(int $enrolmentId, string $date): string
    {
        $e = Enrolment::query()->with('batch.course')->lockForUpdate()->findOrFail($enrolmentId);
        $year = substr($date, 0, 4);
        $prefix = 'CERT-'.$year.'-';
        $last = Enrolment::query()->where('certificate_no', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('certificate_no')->value('certificate_no');
        $no = $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
        $e->update(['certificate_no' => $no, 'certified_on' => $date, 'state' => 'completed']);

        return $no;
    }

    public function setEnrolmentState(int $enrolmentId, string $state): void
    {
        Enrolment::query()->whereKey($enrolmentId)->update(['state' => $state]);
    }

    public function setBatchState(int $batchId, string $state): void
    {
        Batch::query()->whereKey($batchId)->update(['state' => $state]);
    }

    public function recognizeAdvance(int $batchId, string $date): string
    {
        // ⓘ ছেড়ে যাওয়া ছাত্রের অগ্রিম নয় — সেটা ফেরত বা বাজেয়াপ্তের সিদ্ধান্তে যায় (Tab2-এর review, CO ১৯ ডিসেম্বর); আয়ে কেবল নিট (ভ্যাট আদায়ের দিনেই গেছে)
        $payments = EnrolmentPayment::query()->whereIn('enrolment_id', Enrolment::query()->where('batch_id', $batchId)->where('state', '!=', 'dropped')->select('id'))
            ->where('booked_to', 'advance')->whereNull('recognized_ref')->lockForUpdate()->get(['id', 'amount', 'vat']);
        $total = $payments->reduce(fn (string $s, EnrolmentPayment $p): string => bcadd($s, bcsub((string) $p->amount, (string) $p->vat, 4), 4), '0');
        if (bccomp($total, '0', 4) <= 0) {
            return '0.0000';
        }
        $vouchers = app(VoucherService::class);
        $batch = Batch::query()->findOrFail($batchId);
        $narration = __('beauty::academy.recognize_narration', ['batch' => (string) $batch->name]);
        // ⓘ ডেবিট ২১৬১ আগাম / ক্রেডিট ৪৩৮০ আয়
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date, 'branch_id' => (int) $batch->branch_id, 'narration' => $narration], [
            ['account_id' => (int) StandardChart::accountFor(StandardChart::COURSE_FEES_ADVANCE)->id, 'debit' => $total, 'credit' => '0', 'narration' => $narration],
            ['account_id' => (int) StandardChart::accountFor(StandardChart::COURSE_FEES)->id, 'debit' => '0', 'credit' => $total, 'narration' => $narration],
        ]));
        $ref = 'journal:'.$voucher->id;
        EnrolmentPayment::query()->whereKey($payments->pluck('id'))->update(['recognized_ref' => $ref]);
        $batch->update(['recognized_ref' => $ref]);

        return bcadd($total, '0', 4);
    }
}
