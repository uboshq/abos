<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\PointAdjustment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ হাতে পয়েন্ট যোগ/বিয়োগ — কারণসহ, আর অনুমোদনের ছক থাকলে অনুমোদনের পরে (রিওয়ার্ড পয়েন্ট P2, CO/মালিক ২০ ডিসেম্বর ২০২৬;
 * Smile.io/Square-এর "manual adjustment with reason")।
 *
 * ⓘ ছক না থাকলে আগের মতোই সরাসরি খাতায় ([[LoyaltyLedger::adjust()]]) — চাবি `promotion.loyalty_adjust` তখনো পাহারা দেয়।
 * ⓘ ছক থাকলে অনুরোধের কাগজ ([[PointAdjustment]]), অঙ্কটা পয়েন্টের টাকার মূল্য — "৫০০ টাকার বেশি হলে অনুমোদন" বসানো যায়।
 * ⛔ এক ক্রেতার একটা অনুরোধ অপেক্ষায় থাকলে আরেকটা নয়; বিয়োগ ব্যালান্সের বেশি নয় — অনুরোধে আর বসানোর সময়ে, দুইবারই দেখা।
 */
final class PointAdjustments
{
    public const MODULE = 'promotion';

    public const ACTION = 'points_adjust';

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly LoyaltyLedger $ledger,
    ) {}

    /** @param string $points ধনাত্মক = যোগ, ঋণাত্মক = বিয়োগ */
    public function request(Customer $customer, string $points, string $note, bool $neverExpires, User $by): PointAdjustment
    {
        $note = trim($note);
        if (preg_match('/^-?\d+(\.\d{1,4})?$/', $points) !== 1 || bccomp($points, '0', 4) === 0) {
            throw ValidationException::withMessages(['points' => __('promotion::loyalty.not_positive')]);
        }
        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('promotion::loyalty.reason_needed')]);
        }

        $worth = $this->ledger->worthOf(ltrim($points, '-'));
        $flowOn = $this->approvals->requires(self::MODULE, self::ACTION, $worth, class_basename(PointAdjustment::class));

        return DB::transaction(function () use ($customer, $points, $note, $neverExpires, $by, $flowOn, $worth): PointAdjustment {
            $waiting = PointAdjustment::query()->where('customer_id', $customer->id)->where('status', PointAdjustment::PENDING)
                ->lockForUpdate()->exists();
            if ($waiting) {
                throw ValidationException::withMessages(['points' => __('promotion::points.adjust.already_waiting')]);
            }

            $this->assertBalance((int) $customer->id, $points);

            $row = PointAdjustment::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $customer->branch_id,
                'customer_id' => (int) $customer->id,
                'points' => $points,
                'note' => mb_substr($note, 0, 255),
                'never_expires' => $neverExpires,
                'status' => PointAdjustment::PENDING,
                'requested_by' => $by->id,
            ]);

            if (! $flowOn) {
                $this->apply($row);

                return $row->fresh();
            }

            $approval = $this->approvals->request(
                document: $row,
                module: self::MODULE,
                action: self::ACTION,
                amount: $worth,
                reason: __('promotion::points.adjust.word', ['customer' => $customer->name(), 'points' => $points, 'note' => $note]),
                userId: $by->id,
            );

            if ($approval === null) {
                $this->apply($row);

                return $row->fresh();
            }

            $row->forceFill(['approval_id' => $approval->id])->save();

            return $row->fresh();
        });
    }

    /** ⭐ শেষ অনুমোদন পড়লে খাতায়, প্রত্যাখ্যাত হলে কেবল লেখা থাকে ([[ApplyTheSignedPointAdjustment]]) */
    public function applySigned(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $row = PointAdjustment::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();

            if ($row === null || $row->status !== PointAdjustment::PENDING) {
                return;
            }

            if ($approval->status === Approval::REJECTED) {
                $row->forceFill(['status' => PointAdjustment::REJECTED, 'decided_at' => now()])->save();

                return;
            }

            if ($approval->status === Approval::APPROVED) {
                CompanyContext::forCompany((int) $row->company_id, fn () => $this->apply($row));
            }
        });
    }

    private function apply(PointAdjustment $row): void
    {
        // ⓘ ব্যালান্স অনুমোদনের দিনে আবার দেখা — অপেক্ষার মধ্যে পয়েন্ট খরচ হয়ে থাকতে পারে ([[LoyaltyLedger::adjust()]] নিজেও থামায়)
        $entry = $this->ledger->adjust((int) $row->customer_id, (string) $row->points, (string) $row->note, $row->never_expires ? 0 : null);
        $row->forceFill(['status' => PointAdjustment::APPLIED, 'decided_at' => now(), 'loyalty_entry_id' => $entry->id])->save();
    }

    private function assertBalance(int $customerId, string $points): void
    {
        if (bccomp($points, '0', 4) >= 0) {
            return;
        }

        $balance = $this->ledger->balance($customerId);
        $asked = ltrim($points, '-');
        if (bccomp($asked, $balance, 4) > 0) {
            throw ValidationException::withMessages(['points' => __('promotion::loyalty.not_enough', ['asked' => $asked, 'balance' => $balance])]);
        }
    }
}
