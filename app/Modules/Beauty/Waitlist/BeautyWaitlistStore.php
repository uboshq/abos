<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Waitlist;

use App\Core\Engines\Waitlist\Contracts\WaitlistStore;
use App\Core\Services\SmsOutboxService;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\WaitlistEntry;
use App\Modules\Beauty\Models\WaitlistOffer;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — অপেক্ষার তালিকার ডাটা-দরজা ([[\App\Core\Engines\Waitlist\WaitlistEngine]]): bw_waitlist, bw_waitlist_offers, বুকিংয়ের লাইন থেকে খালি ঘর।
 * ⓘ SMS SmsOutboxService দিয়ে, source "beauty_waitlist", source_id = অপেক্ষার সারি; সময় শাখার টাইমজোনে লেখা।
 */
final class BeautyWaitlistStore implements WaitlistStore
{
    private const COLUMNS = ['id', 'branch_id', 'customer_id', 'service_id', 'professional_id', 'wanted_from', 'wanted_to', 'state'];

    public function create(array $row): int
    {
        return (int) WaitlistEntry::query()->create($row)->id;
    }

    public function lockedFind(int $id): ?array
    {
        $row = WaitlistEntry::query()->whereKey($id)->lockForUpdate()->first(self::COLUMNS);

        return $row === null ? null : self::row($row);
    }

    public function update(int $id, array $changes): void
    {
        WaitlistEntry::query()->findOrFail($id)->update($changes);
    }

    public function freedSlot(int $bookingId): ?array
    {
        $booking = Appointment::query()->find($bookingId, ['id', 'branch_id']);
        if ($booking === null) {
            return null;
        }
        $lines = AppointmentLine::query()->where('appointment_id', $bookingId)->get(['service_id', 'professional_id', 'starts_at', 'ends_at']);
        if ($lines->isEmpty()) {
            return null;
        }

        return [
            'booking_id' => $bookingId,
            'branch_id' => (int) $booking->branch_id,
            'from' => CarbonImmutable::parse((string) $lines->min(fn ($l) => (string) $l->getRawOriginal('starts_at')), 'UTC'),
            'to' => CarbonImmutable::parse((string) $lines->max(fn ($l) => (string) $l->getRawOriginal('ends_at')), 'UTC'),
            'lines' => $lines->map(fn ($l): array => ['service_id' => (int) $l->service_id, 'professional_id' => $l->professional_id !== null ? (int) $l->professional_id : null])->values()->all(),
        ];
    }

    public function waiting(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return WaitlistEntry::query()->where('branch_id', $branchId)->whereIn('state', ['waiting', 'notified'])
            ->where('wanted_from', '<=', $from->utc()->format('Y-m-d H:i:s'))->where('wanted_to', '>=', $to->utc()->format('Y-m-d H:i:s'))
            ->orderBy('created_at')->orderBy('id')->get(self::COLUMNS)->map(fn (WaitlistEntry $e): array => self::row($e))->all();
    }

    public function recordOffer(int $entryId, array $slot, ?int $professionalId): bool
    {
        if (WaitlistOffer::query()->where('waitlist_id', $entryId)->where('freed_appointment_id', $slot['booking_id'])->exists()) {
            return false;
        }
        try {
            WaitlistOffer::query()->create([
                'waitlist_id' => $entryId, 'freed_appointment_id' => $slot['booking_id'], 'professional_id' => $professionalId,
                'slot_from' => $slot['from']->utc()->format('Y-m-d H:i:s'), 'slot_to' => $slot['to']->utc()->format('Y-m-d H:i:s'),
            ]);
        } catch (QueryException $e) {
            // ⓘ একই মুহূর্তে দুই ডাক — bwwo_once দেয়াল; দ্বিতীয়টা খবর দেয় না
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }

        return true;
    }

    public function announce(array $entry, array $slot): bool
    {
        // ⛔ মালিকের নিয়ম: চালু না করলে কোনো স্বয়ংক্রিয় SMS নয় — সেটিং beauty.waitlist_sms, ডিফল্ট বন্ধ (Tab3-এর review, ১৯ ডিসেম্বর)
        if (! (bool) app(\App\Core\Services\SettingsService::class)->get('beauty.waitlist_sms', false)) {
            return false;
        }
        $phone = $entry['customer_id'] === null ? '' : (string) DB::table('customers')->when(\App\Core\Support\CompanyContext::id() !== null, fn ($q) => $q->where('company_id', \App\Core\Support\CompanyContext::id()))->where('id', $entry['customer_id'])->value('phone');
        if ($phone === '') {
            return false;
        }
        $tz = (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $slot['branch_id'])->value('timezone') ?: 'Asia/Dhaka');
        $service = Service::query()->find((int) $entry['service_id']);
        $sms = app(SmsOutboxService::class)->queue($phone, __('beauty::foh.waitlist.sms', [
            'service' => (string) ($service?->name_bn ?: $service?->name_en),
            'at' => $slot['from']->setTimezone($tz)->format('d/m H:i'),
        ]), 'beauty_waitlist', (int) $entry['id']);
        WaitlistOffer::query()->where('waitlist_id', $entry['id'])->where('freed_appointment_id', $slot['booking_id'])->update(['sms_outbox_id' => $sms->id]);

        return true;
    }

    /** @return array<string, mixed> */
    private static function row(WaitlistEntry $e): array
    {
        return [
            'id' => (int) $e->id, 'branch_id' => (int) $e->branch_id, 'customer_id' => $e->customer_id !== null ? (int) $e->customer_id : null,
            'service_id' => (int) $e->service_id, 'professional_id' => $e->professional_id !== null ? (int) $e->professional_id : null,
            'wanted_from' => (string) $e->getRawOriginal('wanted_from'), 'wanted_to' => (string) $e->getRawOriginal('wanted_to'), 'state' => (string) $e->state,
        ];
    }
}
