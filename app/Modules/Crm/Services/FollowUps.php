<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\FollowupRun;
use App\Modules\Crm\Models\FollowupSequence;
use App\Modules\Crm\Models\FollowupStep;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ফলো-আপের ধারা (CRM ধাপ C2; NEXUS CrmFollowups — "AFollowUpRemembersItselfTest")।
 *
 * ⭐ নিয়ম:
 *  - একটা ধারা একটা লিড বা গ্রাহকের ওপর চলে, একজন মালিকের হাতে। একই ধারা একজনের ওপর একসাথে দুবার চলে না।
 *  - প্রথম ধাপ শুরুর `after_days` দিন পরে; প্রতিটা পরের ধাপ আগের ধাপের `after_days` দিন পরে।
 *  - দিন এলে ([[runDue()]], প্রতিদিন) ধাপটা মালিকের একটা কাজ হয়ে ওঠে ([[Activities]]), আর ধারা পরের ধাপে যায়।
 *    শেষ ধাপের পরে ধারা "done"।
 *  - লিড গ্রাহক হয়ে গেলে, হারালে, বা কেউ থামালে ধারা "stopped" — আর কাজ ওঠে না।
 * ⓘ SMS/WhatsApp পাঠানো ধাপ আসবে C5-এর যাত্রাপথে, সম্মতি দেখে ([[ConsentRegister]]); এখানে প্রতিটা ধাপ একটা কাজ।
 */
final class FollowUps
{
    public function __construct(private Activities $activities) {}

    public function start(FollowupSequence $sequence, int $ownerUserId, ?Lead $lead = null, ?Customer $customer = null, ?CarbonImmutable $today = null): FollowupRun
    {
        if (($lead === null) === ($customer === null)) {
            throw new InvalidArgumentException('A follow-up runs on one lead or one customer.');
        }
        if (! $sequence->is_active) {
            throw new InvalidArgumentException('This follow-up is switched off.');
        }
        $first = FollowupStep::query()->where('sequence_id', $sequence->getKey())->orderBy('step_no')->first();
        if ($first === null) {
            throw new InvalidArgumentException('This follow-up has no steps.');
        }
        $running = FollowupRun::query()->where('sequence_id', $sequence->getKey())->where('status', 'running')
            ->where($lead ? 'lead_id' : 'customer_id', ($lead ?? $customer)->getKey())->exists();
        if ($running) {
            throw new InvalidArgumentException('This follow-up is already running here.');
        }

        return FollowupRun::query()->create([
            'branch_id' => $customer?->branch_id,
            'sequence_id' => $sequence->getKey(),
            'lead_id' => $lead?->getKey(),
            'customer_id' => $customer?->getKey(),
            'owner_user_id' => $ownerUserId,
            'next_step_no' => $first->step_no,
            'next_due_on' => ($today ?? CarbonImmutable::today())->addDays((int) $first->after_days)->toDateString(),
            'status' => 'running',
        ]);
    }

    public function stop(FollowupRun $run, string $reason): void
    {
        if ($run->status === 'running') {
            $run->forceFill(['status' => 'stopped', 'stop_reason' => $reason, 'next_step_no' => null, 'next_due_on' => null])->save();
        }
    }

    /** ⭐ আজ পর্যন্ত যে ধাপগুলোর দিন এসেছে, সেগুলো কাজ হয়ে ওঠে। ফেরত দেয় কটা কাজ উঠল। */
    public function runDue(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $made = 0;
        $runs = FollowupRun::query()->where('status', 'running')->whereNotNull('next_due_on')
            ->where('next_due_on', '<=', $today->toDateString())->orderBy('id')->get();

        foreach ($runs as $run) {
            $made += DB::transaction(function () use ($run, $today) {
                $run = FollowupRun::acrossBranches()->lockForUpdate()->find($run->getKey());
                if ($run === null || $run->status !== 'running') {
                    return 0;
                }
                if ($run->lead_id !== null) {
                    $lead = Lead::query()->find($run->lead_id);
                    if ($lead === null || in_array($lead->status, [Lead::CONVERTED, Lead::LOST], true)) {
                        $this->stop($run, $lead === null ? 'lead gone' : 'lead '.$lead->status);

                        return 0;
                    }
                }
                $made = 0;
                /* ⓘ একদিনে কয়েকটা ধাপ পড়ে থাকলে (সার্ভার বন্ধ ছিল) সবগুলোই ওঠে, ক্রমে */
                while ($run->status === 'running' && $run->next_due_on !== null && $run->next_due_on->toDateString() <= $today->toDateString()) {
                    $step = FollowupStep::query()->where('sequence_id', $run->sequence_id)->where('step_no', $run->next_step_no)->first();
                    if ($step === null) {
                        $run->forceFill(['status' => 'done', 'next_step_no' => null, 'next_due_on' => null])->save();
                        break;
                    }
                    $this->activities->schedule([
                        'kind' => $step->kind, 'subject' => $step->subject, 'description' => $step->message_text,
                        'due_at' => $run->next_due_on->toDateString().' 10:00:00', 'owner_user_id' => $run->owner_user_id,
                        'lead_id' => $run->lead_id, 'customer_id' => $run->customer_id,
                        'call_direction' => $step->kind === 'call' ? 'out' : null,
                        'followup_run_id' => $run->getKey(), 'followup_step_no' => $step->step_no,
                    ], $run->owner_user_id);
                    $made++;
                    $next = FollowupStep::query()->where('sequence_id', $run->sequence_id)->where('step_no', '>', $step->step_no)
                        ->orderBy('step_no')->first();
                    $run->forceFill($next === null
                        ? ['status' => 'done', 'next_step_no' => null, 'next_due_on' => null]
                        : ['next_step_no' => $next->step_no, 'next_due_on' => $run->next_due_on->addDays((int) $next->after_days)->toDateString()])->save();
                    $run->refresh();
                }

                return $made;
            });
        }

        return $made;
    }
}
