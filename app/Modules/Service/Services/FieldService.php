<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\Actor;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ S6 ধাপ ৩ — মাঠের সেবা (পরিকল্পনার অংশ ১৪; ServiceM8/Salesforce Field Service-এর মতো সাধারণ ধারা)।
 *
 * ⓘ সময় দেওয়া: খোলা জবে, একজন টেকনিশিয়ান, দিন-সময় আর কতক্ষণ; একই টেকনিশিয়ানের একই সময়ে আরেকটা খোলা যাওয়া থাকলে আটকায়।
 * ⓘ টেকনিশিয়ান: পথে → পৌঁছেছি (ফোনের অবস্থান দিলে বসে) → শেষ, গ্রাহকের নাম আর সই নিয়ে; না পারলে "হয়নি" আর কারণ।
 * ⛔ সই ছাড়া "শেষ" হয় না — এটাই সাইটে কাজ বুঝে পাওয়ার প্রমাণ।
 */
final class FieldService
{
    /** ⓘ সইয়ের ছবির সীমা (base64 PNG) — ফোনের পর্দার সইয়ে ৩০–৮০ KB হয় */
    public const SIGNATURE_MAX = 400000;

    /** @param  array{technician_id: int, address: string, contact_phone?: ?string, scheduled_at: string, duration_minutes?: ?int, purpose?: ?string}  $data */
    public function schedule(JobCard $job, array $data): FieldVisit
    {
        if (! $job->isOpen()) {
            throw ValidationException::withMessages(['scheduled_at' => __('service::validation.job_closed')]);
        }
        $technician = Technician::query()->where('is_active', true)->find($data['technician_id']);
        if ($technician === null) {
            throw ValidationException::withMessages(['technician_id' => __('service::validation.technician_inactive')]);
        }
        $start = Carbon::parse($data['scheduled_at']);
        // ⛔ abos-64 (ফাঁক ৬০) — ছুটির দিনের ভেতরে ভিজিট নয়
        if ($technician->off_until !== null && $technician->onLeave() && $start->copy()->startOfDay()->lte($technician->off_until)) {
            throw ValidationException::withMessages(['technician_id' => __('service::validation.technician_on_leave', ['date' => $technician->off_until->format('d/m/Y')])]);
        }
        $minutes = max(15, min(720, (int) ($data['duration_minutes'] ?? 60)));
        $this->assertFree($technician->id, $start, $minutes, null);

        return FieldVisit::query()->create([
            'branch_id' => $job->branch_id, 'job_card_id' => $job->id, 'technician_id' => $technician->id,
            'address' => $data['address'], 'contact_phone' => $data['contact_phone'] ?? null,
            'scheduled_at' => $start, 'duration_minutes' => $minutes, 'state' => FieldVisit::PLANNED,
            'purpose' => $data['purpose'] ?? null, 'created_by' => Actor::userId(),
        ]);
    }

    public function start(FieldVisit $visit): void
    {
        $this->move($visit, [FieldVisit::PLANNED], ['state' => FieldVisit::ON_THE_WAY, 'started_at' => Carbon::now()]);
    }

    public function arrive(FieldVisit $visit, ?float $lat, ?float $lng): void
    {
        $fill = ['state' => FieldVisit::ARRIVED, 'arrived_at' => Carbon::now()];
        if ($lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180) {
            $fill += ['latitude' => $lat, 'longitude' => $lng];
        }
        $this->move($visit, [FieldVisit::PLANNED, FieldVisit::ON_THE_WAY], $fill);
    }

    public function finish(FieldVisit $visit, string $workDone, string $signer, string $signature): void
    {
        if (! self::isSignature($signature)) {
            throw ValidationException::withMessages(['signature' => __('service::validation.signature_needed')]);
        }
        $this->move($visit, [FieldVisit::ARRIVED], [
            'state' => FieldVisit::DONE, 'finished_at' => Carbon::now(), 'work_done' => $workDone,
            'signer_name' => $signer, 'signature' => $signature, 'finished_by' => Actor::userId(),
        ]);
    }

    public function fail(FieldVisit $visit, string $reason, bool $cancel): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['fail_reason' => __('service::validation.reason_needed')]);
        }
        $this->move($visit, FieldVisit::OPEN, [
            'state' => $cancel ? FieldVisit::CANCELLED : FieldVisit::FAILED, 'finished_at' => Carbon::now(),
            'fail_reason' => $reason, 'finished_by' => Actor::userId(),
        ]);
    }

    /** ⓘ কেবল পর্দার আঁকা PNG — অন্য কিছু (SVG, লিংক) নয়, যাতে দেখানোর সময় কিছু চলে না */
    public static function isSignature(string $value): bool
    {
        if (strlen($value) > self::SIGNATURE_MAX || ! str_starts_with($value, 'data:image/png;base64,')) {
            return false;
        }
        $raw = base64_decode(substr($value, 22), true);

        return $raw !== false && strlen($raw) > 200 && str_starts_with($raw, "\x89PNG\r\n\x1a\n");
    }

    private function assertFree(int $technicianId, Carbon $start, int $minutes, ?int $except): void
    {
        $end = $start->copy()->addMinutes($minutes);
        $clash = FieldVisit::query()->where('technician_id', $technicianId)->whereIn('state', FieldVisit::OPEN)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where('scheduled_at', '<', $end)
            ->whereBetween('scheduled_at', [$start->copy()->subHours(12), $end])
            ->get()
            ->first(fn (FieldVisit $v) => $v->scheduled_at->copy()->addMinutes($v->duration_minutes)->gt($start));
        if ($clash !== null) {
            throw ValidationException::withMessages(['scheduled_at' => __('service::validation.technician_busy', ['time' => $clash->scheduled_at->format('d/m H:i')])]);
        }
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $fill
     */
    private function move(FieldVisit $visit, array $from, array $fill): void
    {
        DB::transaction(function () use ($visit, $from, $fill): void {
            /** @var FieldVisit $locked */
            $locked = FieldVisit::query()->lockForUpdate()->findOrFail($visit->id);
            if (! in_array($locked->state, $from, true)) {
                throw ValidationException::withMessages(['state' => __('service::validation.visit_moved')]);
            }
            $locked->forceFill($fill)->save();
            $visit->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
