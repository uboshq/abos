<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\Actor;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\LoanerIssue;
use App\Modules\Service\Models\Trip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ S6 ধাপ ১ — লোনার যন্ত্র আর আনা-নেওয়া (পরিকল্পনার অংশ ১৪; RepairDesk/ServiceM8-এর loaner আর pickup/drop-off)।
 *
 * ⓘ লোনার: একটা জবে একসাথে একটাই; দেওয়ার সময় যন্ত্রটা "বাইরে", ফেরালে "আছে" (নষ্ট হলে "বাতিল")।
 * ⛔ লোনার ফেরত না এলে মেরামত করা যন্ত্র হাতে দেওয়া যায় না ([[JobBilling::deliver()]])। জামানতের টাকা আদায়ের পাতায় — এখানে কেবল অঙ্ক।
 * ⓘ যাত্রা: পরিকল্পনা → হয়েছে/হয়নি/বাতিল; খরচ থাকলে টাকার কাজের বিলে সেবা পণ্য হয়ে ওঠে ([[JobBilling::linesFor()]])।
 */
final class JobLogistics
{
    public function lend(JobCard $job, Loaner $loaner, ?string $deposit): LoanerIssue
    {
        return DB::transaction(function () use ($job, $loaner, $deposit): LoanerIssue {
            /** @var Loaner $locked */
            $locked = Loaner::query()->lockForUpdate()->findOrFail($loaner->id);
            if ($locked->status !== Loaner::AVAILABLE) {
                throw ValidationException::withMessages(['loaner_id' => __('service::validation.loaner_not_available')]);
            }
            if ($job->openLoaner() !== null) {
                throw ValidationException::withMessages(['loaner_id' => __('service::validation.loaner_already_out')]);
            }
            if (! $job->isOpen()) {
                throw ValidationException::withMessages(['loaner_id' => __('service::validation.job_closed')]);
            }

            $locked->forceFill(['status' => Loaner::OUT])->save();

            return LoanerIssue::query()->create([
                'loaner_id' => $locked->id, 'job_card_id' => $job->id, 'issued_at' => Carbon::now(),
                'deposit_amount' => $deposit ?? (string) $locked->deposit_amount, 'issued_by' => Actor::userId(),
            ]);
        });
    }

    public function takeBack(JobCard $job, bool $damaged, ?string $note): LoanerIssue
    {
        return DB::transaction(function () use ($job, $damaged, $note): LoanerIssue {
            $issue = LoanerIssue::query()->where('job_card_id', $job->id)->whereNull('returned_at')->lockForUpdate()->first();
            if ($issue === null) {
                throw ValidationException::withMessages(['loaner' => __('service::validation.no_loaner_out')]);
            }
            if ($damaged && trim((string) $note) === '') {
                throw ValidationException::withMessages(['return_note' => __('service::validation.reason_needed')]);
            }

            $issue->forceFill(['returned_at' => Carbon::now(), 'damaged' => $damaged, 'return_note' => $note, 'received_by' => Actor::userId()])->save();
            Loaner::query()->whereKey($issue->loaner_id)->update(['status' => $damaged ? Loaner::RETIRED : Loaner::AVAILABLE]);

            return $issue;
        });
    }

    /** @param  array{kind: string, address: string, contact_phone?: ?string, scheduled_on: string, slot?: ?string, rider?: ?string, fee?: ?string, note?: ?string}  $data */
    public function plan(JobCard $job, array $data): Trip
    {
        if ($data['kind'] === Trip::DROP && ! in_array($job->status, [JobCard::READY], true)) {
            throw ValidationException::withMessages(['kind' => __('service::validation.drop_when_ready')]);
        }
        if ($data['kind'] === Trip::PICKUP && $job->status !== JobCard::RECEIVED) {
            throw ValidationException::withMessages(['kind' => __('service::validation.pickup_when_received')]);
        }

        return Trip::query()->create([...$data, 'job_card_id' => $job->id, 'state' => Trip::PLANNED,
            'fee' => $data['fee'] ?? '0', 'created_by' => Actor::userId()]);
    }

    public function settle(Trip $trip, string $state, ?string $note): Trip
    {
        if ($trip->state !== Trip::PLANNED || ! in_array($state, [Trip::DONE, Trip::FAILED, Trip::CANCELLED], true)) {
            throw ValidationException::withMessages(['state' => __('service::validation.trip_settled')]);
        }
        if ($state !== Trip::DONE && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => __('service::validation.reason_needed')]);
        }
        // ⛔ বিল হয়ে যাওয়া কাজের যাত্রা বাতিল করলে বিলে ভুল অঙ্ক থাকত — তখন আগে বিল বাতিল
        if ($state === Trip::CANCELLED && $trip->job?->sales_invoice_id !== null && $trip->job->invoice?->status !== \App\Core\Support\DocumentStatus::CANCELLED) {
            throw ValidationException::withMessages(['state' => __('service::validation.trip_on_bill')]);
        }

        $trip->forceFill(['state' => $state, 'note' => $note ?? $trip->note, 'done_at' => Carbon::now(), 'done_by' => Actor::userId()])->save();

        return $trip;
    }
}
