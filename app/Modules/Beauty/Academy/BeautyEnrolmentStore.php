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

        return ['fee' => bcadd((string) $b->course->fee, '0', 4), 'installments' => (int) $b->course->installments, 'min_attendance' => (string) $b->course->min_attendance,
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

    public function takePayment(int $enrolmentId, string $amount, int $moneyAccountId, bool $toIncome, ?int $by): string
    {
        $vouchers = app(VoucherService::class);
        if (! $vouchers->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::academy.v.money_account')]);
        }
        $e = Enrolment::query()->with(['student', 'batch'])->findOrFail($enrolmentId);
        $narration = __('beauty::academy.payment_narration', ['student' => (string) $e->student?->name, 'batch' => (string) $e->batch?->name]);
        $head = StandardChart::accountFor($toIncome ? StandardChart::COURSE_FEES : StandardChart::COURSE_FEES_ADVANCE);
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::RECEIPT, 'trx_date' => CarbonImmutable::today()->toDateString(),
            'branch_id' => (int) ($e->batch?->branch_id ?? CompanyContext::branchId()), 'narration' => $narration],
            $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) $head->id, toAccountId: $moneyAccountId, amount: $amount)));
        EnrolmentPayment::query()->create(['enrolment_id' => $enrolmentId, 'amount' => $amount, 'paid_on' => CarbonImmutable::today()->toDateString(),
            'voucher_id' => $voucher->id, 'booked_to' => $toIncome ? 'income' : 'advance', 'created_by' => $by]);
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
        $payments = EnrolmentPayment::query()->whereIn('enrolment_id', Enrolment::query()->where('batch_id', $batchId)->select('id'))
            ->where('booked_to', 'advance')->whereNull('recognized_ref')->lockForUpdate()->get(['id', 'amount']);
        $total = $payments->reduce(fn (string $s, EnrolmentPayment $p): string => bcadd($s, (string) $p->amount, 4), '0');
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
