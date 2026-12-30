<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Models\Approval;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomChange;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ BOM বদলের প্রস্তাব (ECO) আর কার্যকর তারিখ (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬; SAP ECM-এর change number +
 *   valid-from, D365-এর BOM version dates + approval, Odoo PLM-এর ECO)।
 *
 * পথ:
 *   ১. প্রস্তাব — চালু সংস্করণের কপি, খসড়া (বন্ধ) + ECO কাগজ। খসড়াটা বদলানো যায় (কোনো আদেশ ধরেনি)।
 *   ২. পাঠানো — কবে থেকে আর কেন; অনুমোদনের ছক থাকলে সই চায়, আর অপেক্ষার সময় খসড়া আর বদলায় না (সই যা দেখেছে তা-ই চালু হবে)।
 *      ⛔ ছক নেই বা বন্ধ = সাথে সাথে চালু (বন্ধ মানে বন্ধ — মালিক, ২২ ডিসেম্বর)।
 *   ৩. চালু — নতুনটার কার্যকর শুরু সেই দিন; একই কোডের আগেরগুলো তার আগের দিন শেষ। আজ বা আগে হলে আগেরগুলো বন্ধ; সামনে
 *      হলে আগেরটা সেদিন পর্যন্ত চলে — আদেশ কোন সংস্করণে, তা আদেশের তারিখ ঠিক করে ([[Bom::effectiveOn()]])।
 *   ⓘ "না" হলে ECO ফেরানো, খসড়া বন্ধই থাকে — বদলে আবার পাঠানো চলে। বাতিলে খসড়া মোছা (soft delete) — আদেশ কখনো ধরেনি।
 */
final class BomChanges
{
    public const MODULE = 'production';

    public const ACTION = 'bom_change';

    public function __construct(private readonly NumberSeriesEngine $numbers, private readonly ApprovalEngine $approvals) {}

    /** অনুমোদনের ছক আছে আর চালু — তখন নতুন সংস্করণ সই ছাড়া চালু হয় না */
    public function needsSignature(): bool
    {
        return $this->approvals->hasFlow(self::MODULE, self::ACTION) && ! $this->approvals->isSwitchedOff(self::MODULE, self::ACTION);
    }

    /** ⭐ প্রস্তাব — খসড়া কপি + ECO */
    public function propose(Bom $from, ?string $reason = null): BomChange
    {
        return DB::transaction(function () use ($from, $reason): BomChange {
            $last = (int) Bom::query()->withTrashed()->where('code', $from->code)->lockForUpdate()->max('version');

            // ⛔ একই কোডে একটা খোলা প্রস্তাবই — দুই খসড়া একসাথে চালু হতে চাইলে কোনটা আগে, কেউ জানত না
            $open = BomChange::query()->whereIn('status', [BomChange::DRAFT, BomChange::WAITING, BomChange::REJECTED])
                ->whereHas('bom', fn ($q) => $q->where('code', $from->code))->first();
            if ($open !== null) {
                throw ValidationException::withMessages(['bom' => __('production::message.eco_open_exists', ['no' => $open->document_no])]);
            }

            $copy = Bom::query()->create([
                'company_id' => $from->company_id, 'product_id' => $from->product_id, 'code' => $from->code, 'version' => $last + 1,
                'yield_qty' => $from->yield_qty, 'is_active' => false, 'backflush' => (bool) $from->backflush, 'purpose' => $from->purpose ?? Bom::MAKE, 'note' => $from->note, 'created_by' => auth()->id(),
            ]);

            foreach ($from->lines as $line) {
                BomLine::query()->create(['bom_id' => $copy->id, 'product_id' => $line->product_id, 'kind' => $line->kind,
                    'qty' => $line->qty, 'scrap_percent' => $line->scrap_percent, 'sort' => $line->sort, 'cost_share' => $line->cost_share,
                    'substitute_product_id' => $line->substitute_product_id, 'substitute_ratio' => $line->substitute_ratio ?? '1']);
            }

            foreach ($from->steps as $step) {
                BomStep::query()->create(['bom_id' => $copy->id, 'work_center_id' => $step->work_center_id, 'name' => $step->name,
                    'minutes' => $step->minutes, 'setup_minutes' => $step->setup_minutes, 'sort' => $step->sort, 'qc_spec_id' => $step->qc_spec_id]);
            }

            return BomChange::query()->create([
                'document_no' => $this->numbers->next(BomChange::NUMBER_SERIES),
                'bom_id' => $copy->id, 'from_bom_id' => $from->id, 'reason' => $reason, 'status' => BomChange::DRAFT,
                'requested_by' => auth()->id(),
            ]);
        });
    }

    /**
     * ⭐ পাঠানো — কবে থেকে, কেন। ছক থাকলে সই চায় (অপেক্ষায়), নইলে সাথে সাথে চালু।
     * ⛔ কার্যকর দিন আজের আগে নয় — অতীতের আদেশ পেছনে গিয়ে অন্য সংস্করণ পেত।
     */
    public function submit(BomChange $change, ?string $effectiveFrom = null, ?string $reason = null): BomChange
    {
        $day = CarbonImmutable::parse($effectiveFrom !== null && $effectiveFrom !== '' ? $effectiveFrom : 'today')->startOfDay();
        if ($day->lessThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['effective_from' => __('production::message.eco_not_in_past')]);
        }

        $change = DB::transaction(function () use ($change, $day, $reason): BomChange {
            $change = BomChange::query()->whereKey($change->id)->lockForUpdate()->firstOrFail();
            if (! $change->isOpen()) {
                throw ValidationException::withMessages(['status' => __('production::message.eco_not_open')]);
            }

            $change->forceFill(['effective_from' => $day->toDateString(), 'reason' => $reason ?? $change->reason, 'status' => BomChange::WAITING])->save();

            $approval = $this->approvals->request(
                document: $change,
                module: self::MODULE,
                action: self::ACTION,
                amount: null,
                reason: $change->document_no.' · '.$change->bom?->code.' v'.$change->bom?->version.' · '.$day->toDateString(),
            );

            if ($approval === null) {
                $this->apply($change, (int) (auth()->id() ?? 0));
            }

            return $change;
        });

        return $change->fresh();
    }

    /** ⭐ শেষ সই পড়লে চালু, "না"-তে ফেরানো — অপেক্ষার বাইরের কাগজে কিছু নয় ([[ApplyTheSignedBomChange]]) */
    public function applySigned(Approval $approval, ?int $signer = null): void
    {
        DB::transaction(function () use ($approval, $signer): void {
            $change = BomChange::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();

            if ($change === null || $change->status !== BomChange::WAITING) {
                return;
            }

            if ($approval->status === Approval::APPROVED) {
                $this->apply($change, (int) ($signer ?? 0));
            } elseif ($approval->status === Approval::REJECTED) {
                $change->forceFill(['status' => BomChange::REJECTED, 'decided_by' => $signer ?: null, 'decided_at' => now()])->save();
            }
        });
    }

    /** ⭐ বাতিল — খোলা প্রস্তাবে; খসড়া সংস্করণ মোছা (কোনো আদেশ ধরেনি) */
    public function cancel(BomChange $change): BomChange
    {
        return DB::transaction(function () use ($change): BomChange {
            $change = BomChange::query()->whereKey($change->id)->lockForUpdate()->firstOrFail();
            if (! $change->isOpen()) {
                throw ValidationException::withMessages(['status' => __('production::message.eco_not_open')]);
            }

            $change->forceFill(['status' => BomChange::CANCELLED, 'decided_by' => auth()->id(), 'decided_at' => now()])->save();
            Bom::query()->whereKey($change->bom_id)->where('is_active', false)->first()?->delete();

            return $change;
        });
    }

    /** ⓘ খসড়া সংস্করণ এখন বদলানো যায় কি না — অপেক্ষায় থাকলে নয় (সই যা দেখেছে তা-ই চালু হবে) */
    public function lockedForEdit(Bom $bom): bool
    {
        return BomChange::query()->where('bom_id', $bom->id)->where('status', BomChange::WAITING)->exists();
    }

    /**
     * ⛔ সরাসরি বদলানো কেন আটকা — null মানে বদলানো চলে।
     *
     * ⓘ সইয়ের ছক চালু থাকলে সারি বদলায় কেবল খোলা প্রস্তাবের খসড়ায়। বন্ধ করা BOM-ও আটকা: নইলে বন্ধ করে, বদলে, আবার চালু
     *   করলেই সই এড়ানো যেত। ছক নেই বা বন্ধ = আগের মতোই।
     */
    public function editBlockedBy(Bom $bom): ?string
    {
        if ($this->lockedForEdit($bom)) {
            return (string) __('production::message.eco_waiting_locked');
        }

        return $this->needsSignature() && ! $this->isOpenDraft($bom) ? (string) __('production::message.eco_edit_needs_change') : null;
    }

    /**
     * ⛔ বোতাম চেপে চালু করা কেন আটকা — প্রস্তাবের খসড়া চালু হয় কেবল "পাঠান" দিয়ে (ছক থাকলে সইয়ের পরে); আর ছক চালু থাকলে
     *   একই কোডের অন্য সংস্করণ চালু থাকতে পুরনোটা ফেরানো মানে রেসিপি বদল, সেটাও প্রস্তাবে।
     */
    public function turnOnBlockedBy(Bom $bom): ?string
    {
        if ($this->isOpenDraft($bom) || $this->lockedForEdit($bom)) {
            return (string) __('production::message.eco_turn_on_by_sending');
        }

        $other = $this->needsSignature()
            && Bom::query()->where('code', $bom->code)->whereKeyNot($bom->id)->where('is_active', true)->exists();

        return $other ? (string) __('production::message.eco_edit_needs_change') : null;
    }

    /** ⓘ খোলা প্রস্তাবের খসড়া সংস্করণ — বদলানো যায়, কিন্তু নিজে থেকে চালু হয় না */
    public function isOpenDraft(Bom $bom): bool
    {
        return BomChange::query()->where('bom_id', $bom->id)->whereIn('status', [BomChange::DRAFT, BomChange::REJECTED])->exists();
    }

    private function apply(BomChange $change, int $by): void
    {
        $new = Bom::query()->whereKey($change->bom_id)->lockForUpdate()->firstOrFail();
        $day = CarbonImmutable::parse($change->effective_from ?? 'today')->startOfDay();
        $now = ! $day->greaterThan(CarbonImmutable::today());

        $new->forceFill(['is_active' => true, 'effective_from' => $day->toDateString(), 'effective_to' => null])->save();

        foreach (Bom::query()->where('code', $new->code)->whereKeyNot($new->id)->where('is_active', true)->lockForUpdate()->get() as $old) {
            $end = $day->subDay()->toDateString();
            $keepEnd = $old->effective_to !== null && $old->effective_to->toDateString() < $end ? $old->effective_to->toDateString() : $end;
            $old->forceFill(['effective_to' => $keepEnd, 'is_active' => $now ? false : true])->save();
        }

        $change->forceFill(['status' => BomChange::APPLIED, 'decided_by' => $by > 0 ? $by : null, 'decided_at' => now()])->save();
    }
}
