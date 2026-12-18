<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Models\Attachment;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobContact;
use App\Modules\Service\Models\JobUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৪ — একই যন্ত্রের বাড়তি টিকিট আসলটায় মেলানো।
 *   ⓘ বাড়তিটা কেবল শুরুর ধাপে (জমা / রোগনির্ণয় / সম্মতির অপেক্ষা), কোটেশনের লাইন, বিল, ধরা মাল আর লোনার ছাড়া —
 *   টাকা বা মালের কিছু থাকলে মেলানো নয়, আগে সেটা মেটাতে হয়। একই গ্রাহকের ফোন হতে হবে।
 *   ⓘ যা যায়: অগ্রগতি, যোগাযোগের খাতা, ছবি/ফাইল; তারপর বাড়তিটা বাতিল (কারণে আসলটার নম্বর), দুটোতেই অডিট।
 */
final class JobMerge
{
    public const FROM_STATES = [JobCard::RECEIVED, JobCard::DIAGNOSING, JobCard::AWAITING_CONSENT];

    public function __construct(private readonly JobWorkflow $workflow, private readonly JobParts $parts) {}

    public function merge(JobCard $extra, JobCard $keep): JobCard
    {
        return DB::transaction(function () use ($extra, $keep): JobCard {
            $ids = [$extra->id, $keep->id];
            sort($ids);
            $locked = JobCard::query()->lockForUpdate()->whereKey($ids)->get()->keyBy('id');
            /** @var JobCard $from */
            $from = $locked[$extra->id];
            /** @var JobCard $into */
            $into = $locked[$keep->id];
            $why = match (true) {
                $from->id === $into->id => 'merge_same',
                ! in_array($from->status, self::FROM_STATES, true) => 'merge_stage',
                ! in_array($into->status, JobCard::OPEN_STATES, true) => 'merge_into_closed',
                \App\Core\Services\PartyMessages::phone($from->customer_phone) === null
                    || \App\Core\Services\PartyMessages::phone($from->customer_phone) !== \App\Core\Services\PartyMessages::phone($into->customer_phone) => 'merge_other_customer',
                $from->sales_invoice_id !== null || $from->lines()->exists() || $this->parts->held($from) !== [] || $from->openLoaner() !== null => 'merge_has_money',
                default => null,
            };
            if ($why !== null) {
                throw ValidationException::withMessages(['into' => __('service::validation.'.$why)]);
            }

            JobUpdate::query()->where('job_card_id', $from->id)->update(['job_card_id' => $into->id]);
            JobContact::query()->where('job_card_id', $from->id)->update(['job_card_id' => $into->id]);
            Attachment::query()->where('source_entity', JobCard::drillSourceType())->where('source_entity_id', $from->id)
                ->update(['source_entity_id' => $into->id]);

            $from->forceFill(['merged_into_id' => $into->id])->save();
            $this->workflow->move($from, JobCard::CANCELLED, __('service::message.merged_into', ['no' => $into->document_no]));
            $into->auditAction('merged_in', $from->document_no);

            return $into;
        });
    }
}
