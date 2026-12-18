<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\Actor;
use App\Models\Approval;
use App\Modules\Service\Models\GoodwillRequest;
use App\Modules\Service\Models\JobCard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৩ — বিনা টাকার "গুডউইল" মেরামত (ServiceTitan/Shopmonkey "goodwill"):
 *   কাউন্টার কারণ লিখে চায় → সই ([[ApprovalEngine]], কাজ `goodwill`) → "হ্যাঁ" হলে কাজ বিনা টাকার ([[JobCard::isChargeable()]])।
 *
 *   ⛔ মালিকের নিয়ম: কোনো ছাড় সই ছাড়া নয় — ছক না বসানো থাকলে ইঞ্জিনের নিজের নিয়ম (জমাই অনুমোদন), প্যাকেজের ছাড়ের মতোই।
 *   ⛔ সইয়ের টাকা চাওয়ার দিনের মোট — চাওয়ার পর থেকে কোটেশন বদলানো যায় না ([[JobWorkflow::quote()]]), নইলে ছোট সইয়ে বড় কাজ ফ্রি হতো।
 *   ⓘ বিল হয়ে গেলে বা হাতে দেওয়া হলে চাওয়া যায় না; একটা কাজে একবার (অপেক্ষায় বা "হ্যাঁ" থাকলে আবার নয়; "না" হলে আবার চাওয়া যায়)।
 */
final class Goodwill
{
    public const MODULE = 'service';

    public const ACTION = 'goodwill';

    public function __construct(private readonly ApprovalEngine $approvals, private readonly JobBilling $billing) {}

    public function ask(JobCard $job, string $reason): GoodwillRequest
    {
        return DB::transaction(function () use ($job, $reason): GoodwillRequest {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $this->mustBe($locked->isChargeable(), 'goodwill_not_chargeable');
            $this->mustBe($locked->sales_invoice_id === null && ! in_array($locked->status, [JobCard::DELIVERED, JobCard::CANCELLED], true), 'goodwill_too_late');
            $this->mustBe(! GoodwillRequest::query()->where('job_card_id', $locked->id)->whereIn('status', [GoodwillRequest::WAITING, GoodwillRequest::APPROVED])->exists(), 'goodwill_already');
            $amount = bcadd($this->billing->total($locked), '0', 4);
            $this->mustBe(bccomp($amount, '0', 4) > 0, 'goodwill_nothing');

            $request = GoodwillRequest::query()->create(['job_card_id' => $locked->id, 'amount' => $amount, 'reason' => $reason,
                'status' => GoodwillRequest::WAITING, 'asked_by' => Actor::userId()]);
            $approval = $this->approvals->request(
                document: $request,
                module: self::MODULE,
                action: self::ACTION,
                amount: $amount,
                reason: $request->drillDocumentNo().' · '.$locked->document_no.' · '.__('service::field.goodwill').' '.\App\Core\Support\Money::format($amount),
                userId: Actor::userId(),
            );
            if ($approval === null) {
                $this->decide($request, $locked, true, Actor::userId());
            }

            return $request->fresh();
        });
    }

    /** ⭐ শেষ সই: "হ্যাঁ" — কাজ বিনা টাকার; "না" — কাজ আগের মতো টাকার */
    public function applySigned(Approval $approval, ?int $signer = null): void
    {
        DB::transaction(function () use ($approval, $signer): void {
            $request = GoodwillRequest::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();
            if ($request === null || $request->status !== GoodwillRequest::WAITING
                || ! in_array($approval->status, [Approval::APPROVED, Approval::REJECTED], true)) {
                return;
            }
            $job = JobCard::query()->withoutGlobalScopes()->lockForUpdate()->find($request->job_card_id);
            $this->decide($request, $job, $approval->status === Approval::APPROVED, $signer);
        });
    }

    private function decide(GoodwillRequest $request, ?JobCard $job, bool $yes, ?int $by): void
    {
        // ⓘ সইয়ের মধ্যে বিল হয়ে গেলে "হ্যাঁ"-তেও কিছু বদলায় না — টাকা ফেরত আলাদা পথে (বিক্রয় ফেরত)
        $yes = $yes && $job !== null && $job->sales_invoice_id === null
            // ⓘ রিভিউ (abos-64): চাওয়ার পরে মোট বাড়লে (রাখার ভাড়া, সারচার্জ) ছোট অঙ্কের স্বাক্ষরে বড় মাফ নয় — নতুন করে চাইতে হবে
            && bccomp($this->billing->total($job), (string) $request->amount, 4) <= 0;
        $request->forceFill(['status' => $yes ? GoodwillRequest::APPROVED : GoodwillRequest::REJECTED, 'decided_by' => $by, 'decided_at' => Carbon::now()])->save();
        if ($yes) {
            $job->forceFill(['goodwill_at' => Carbon::now()])->save();
        }
    }

    /** ⓘ চাওয়া থেকে সিদ্ধান্ত পর্যন্ত, আর "হ্যাঁ"-র পরে — কোটেশন বদলানো যায় না */
    public static function locksQuote(JobCard $job): bool
    {
        return $job->goodwill_at !== null
            || GoodwillRequest::query()->where('job_card_id', $job->id)->where('status', GoodwillRequest::WAITING)->exists();
    }

    private function mustBe(bool $ok, string $key): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['goodwill_reason' => __('service::validation.'.$key)]);
        }
    }
}
