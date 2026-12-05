<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\User;
use App\Modules\SalesIntel\Models\TargetPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * লক্ষ্য আর বাজেটের সংস্করণ — বানানো, ভরা, জমা, সিদ্ধান্ত (নমুনা v3 পর্দা ১০, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ অনুমোদিত সংস্করণে তালা: বদলাতে [[newVersion()]] — আগেরটার সারি নকল করে নতুন খসড়া, `supersedes_id`-এ আগেরটা;
 *    আগেরটা যেমন ছিল তেমনই থাকে (অডিট আর পুরনো রিপোর্ট যেন না বদলায়)।
 * ⛔ অনুমোদন অনুমোদন ইঞ্জিনে ([[ApprovalEngine::request()]], এন্ট্রির একই পথ) — নিজে নিজে পাস নয়। ছক না থাকলে "জমা" থেকে যায়,
 *    আর `sales_intel.target.approve` চাবির মানুষ (GM/CEO) পাতায় সিদ্ধান্ত দেন ([[decide()]]); ছক থাকলে সিদ্ধান্ত ইনবক্সে।
 * ⛔ যিনি জমা দিলেন তিনি নিজে অনুমোদন দেন না।
 */
final class TargetPlans
{
    // ⓘ মডিউল এন্ট্রির একই (sales_intel); নিজের ধ্রুবকে, যাতে চাওয়াটা `self::MODULE, self::ACTION` পড়া যায় (EveryApprovalAskedForCanBeConfiguredTest)
    public const MODULE = EntryService::MODULE;

    public const ACTION = 'target_plan';

    public function __construct(private readonly ApprovalEngine $engine) {}

    /** বছরের চালু সংস্করণ — সবচেয়ে বড় নম্বরের অনুমোদিত; না থাকলে null */
    public function approved(int $year): ?TargetPlan
    {
        return TargetPlan::query()->where('year', $year)->where('status', 'approved')->orderByDesc('version')->first();
    }

    /** বছরের সবচেয়ে নতুন সংস্করণ, যে অবস্থাতেই থাক */
    public function latest(int $year): ?TargetPlan
    {
        return TargetPlan::query()->where('year', $year)->orderByDesc('version')->first();
    }

    /**
     * নতুন সংস্করণ — সবচেয়ে নতুনটার সারি নকল করে খসড়া।
     *
     * ⛔ একটা খসড়া বা জমা থাকা অবস্থায় আরেকটা নয় — দুই খসড়া মানে দুই রকম সত্য।
     */
    public function newVersion(int $year, User $by, ?string $note = null): TargetPlan
    {
        return DB::transaction(function () use ($year, $by, $note): TargetPlan {
            $from = TargetPlan::query()->where('year', $year)->orderByDesc('version')->lockForUpdate()->first();

            if ($from !== null && in_array($from->status, ['draft', 'submitted', 'returned'], true)) {
                throw ValidationException::withMessages(['plan' => __('sales_intel::target.open_version_exists', ['v' => $from->version])]);
            }

            $plan = new TargetPlan(['year' => $year, 'version' => $from === null ? 1 : $from->version + 1, 'note' => $note, 'supersedes_id' => $from?->id]);
            $plan->forceFill(['status' => 'draft', 'created_by' => $by->id, 'updated_by' => $by->id])->save();

            if ($from !== null) {
                foreach ($from->targets()->get() as $line) {
                    $plan->targets()->create($line->only(['month', 'kind', 'distributor_id', 'sr_member_id', 'amount']));
                }
                foreach ($from->budgets()->get() as $line) {
                    $plan->budgets()->create($line->only(['month', 'geo_unit_id', 'product_id', 'qty', 'amount']));
                }
            }

            return $plan;
        });
    }

    /**
     * খসড়ার একটা মাসের সারি বসানো — আগের সেই মাসের সারি মুছে নতুনগুলো।
     *
     * @param  list<array{kind: string, distributor_id?: int|null, sr_member_id?: int|null, amount: string|int|float}>  $targets
     * @param  list<array{geo_unit_id: int, product_id?: int|null, qty?: string|int|float|null, amount: string|int|float}>  $budgets
     */
    public function saveMonth(TargetPlan $plan, int $month, array $targets, array $budgets, User $by): TargetPlan
    {
        $this->mustBeOpen($plan);

        return DB::transaction(function () use ($plan, $month, $targets, $budgets, $by): TargetPlan {
            $plan->targets()->where('month', $month)->delete();
            $plan->budgets()->where('month', $month)->delete();

            foreach ($targets as $t) {
                $plan->targets()->create([
                    'month' => $month, 'kind' => $t['kind'],
                    'distributor_id' => $t['kind'] === 'lifting' ? ($t['distributor_id'] ?? null) : null,
                    'sr_member_id' => $t['kind'] === 'secondary' ? ($t['sr_member_id'] ?? null) : null,
                    'amount' => Money::round(Money::of($t['amount']), Money::SCALE),
                ]);
            }
            foreach ($budgets as $b) {
                $plan->budgets()->create([
                    'month' => $month, 'geo_unit_id' => $b['geo_unit_id'], 'product_id' => $b['product_id'] ?? null,
                    'qty' => ($b['qty'] ?? '') === '' ? null : Money::of($b['qty']),
                    'amount' => Money::round(Money::of($b['amount']), Money::SCALE),
                ]);
            }

            $plan->forceFill(['updated_by' => $by->id])->save();

            return $plan->refresh();
        });
    }

    /** জমা — ইঞ্জিনে অনুরোধ; ছক না থাকলে "জমা" থেকে যায়, GM/CEO-র অপেক্ষায় */
    public function submit(TargetPlan $plan, User $by): TargetPlan
    {
        $this->mustBeOpen($plan);

        if (! $plan->targets()->exists() && ! $plan->budgets()->exists()) {
            throw ValidationException::withMessages(['plan' => __('sales_intel::target.nothing_to_submit')]);
        }

        return DB::transaction(function () use ($plan, $by): TargetPlan {
            $plan->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'updated_by' => $by->id])->save();

            $this->engine->request(
                $plan,
                self::MODULE,
                self::ACTION,
                (string) $plan->targets()->sum('amount'),
                reason: __('sales_intel::target.request', ['year' => $plan->year, 'v' => $plan->version]),
                userId: (int) $by->id,
                matchOn: ['year' => $plan->year, 'version' => $plan->version],
            );

            return $plan->refresh();
        });
    }

    /**
     * পাতায় সিদ্ধান্ত — ইঞ্জিনের ছক না থাকলে। ⛔ চাবি লাগে, নিজের জমায় নয়, কেবল "জমা" অবস্থায়, আর ছক থাকলে ইনবক্সে।
     *
     * @param  'approved'|'returned'|'rejected'  $outcome
     */
    public function decide(TargetPlan $plan, User $by, string $outcome, ?string $note = null): TargetPlan
    {
        if (! $by->can('sales_intel.target.approve')) {
            throw ValidationException::withMessages(['plan' => __('sales_intel::target.no_key')]);
        }
        if ((int) $plan->getAttribute('updated_by') === (int) $by->id && $plan->status === 'submitted') {
            throw ValidationException::withMessages(['plan' => __('sales_intel::target.own_plan')]);
        }
        if ($plan->status !== 'submitted') {
            throw ValidationException::withMessages(['plan' => __('sales_intel::target.not_waiting')]);
        }
        if ($this->openRequest($plan) !== null) {
            throw ValidationException::withMessages(['plan' => __('sales_intel::target.in_inbox')]);
        }
        if ($outcome !== 'approved' && trim((string) $note) === '') {
            throw ValidationException::withMessages(['decision_note' => __('sales_intel::target.reason_needed')]);
        }

        $plan->forceFill(['status' => $outcome, 'decided_by' => $by->id, 'decided_at' => now(), 'note' => $outcome === 'approved' ? $plan->note : $note])->save();

        return $plan;
    }

    /** ইঞ্জিনের শেষ সিদ্ধান্ত সংস্করণে বসানো ([[MoveTheTargetPlanOnItsDecision]] শ্রোতা থেকে) */
    public function decided(Approval $approval): void
    {
        $plan = TargetPlan::query()->find((int) $approval->approvable_id);

        if ($plan === null || $plan->status !== 'submitted') {
            return;
        }

        $status = match ((string) $approval->status) {
            Approval::APPROVED => 'approved',
            Approval::REJECTED => 'rejected',
            Approval::RETURNED => 'returned',
            default => null,
        };

        if ($status !== null) {
            $plan->forceFill(['status' => $status, 'decided_at' => now()])->save();
        }
    }

    private function mustBeOpen(TargetPlan $plan): void
    {
        if (! in_array($plan->status, ['draft', 'returned'], true)) {
            throw ValidationException::withMessages(['plan' => __('sales_intel::target.locked', ['v' => $plan->version])]);
        }
    }

    private function openRequest(TargetPlan $plan): ?Approval
    {
        return Approval::query()->where('approvable_type', $plan->getMorphClass())->where('approvable_id', $plan->id)
            ->where('module', self::MODULE)->where('action', self::ACTION)->where('status', Approval::PENDING)->first();
    }
}
