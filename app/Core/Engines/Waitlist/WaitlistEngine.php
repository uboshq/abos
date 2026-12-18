<?php

declare(strict_types=1);

namespace App\Core\Engines\Waitlist;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Engines\Waitlist\Contracts\WaitlistStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ অপেক্ষার তালিকা — এক জায়গায় (বিউটি B2, abos-64; মালিকের নিয়ম: কাজ Core ইঞ্জিনে, মডিউল কেবল ডাটা-দরজা বাঁধে)।
 *
 * ⓘ ঘর খালি হলে ([[\App\Core\Engines\Booking\Contracts\SlotFreed]]) — মেলে এমন প্রথম জন (পুরোনোটা আগে) একটা SMS পান:
 *   সেবা মেলে, পছন্দের কর্মী না থাকলে যেকোনো কর্মী, থাকলে সেই কর্মী, আর চাওয়া পরিসরের ভেতরে পুরো ঘরটা।
 * ⓘ একই ঘরের খবর একজনকে একবারই ([[WaitlistStore::recordOffer()]] unique); একই ঘর আবার খালি হলে (আবার বাতিল) পরের জন।
 * ⓘ বুকিং কেবল [[BookingEngine::book()]] দিয়ে — ঘর ততক্ষণে অন্য কেউ নিলে SlotTaken; idempotency কী = "waitlist:<id>"।
 */
final class WaitlistEngine
{
    public const WAITING = 'waiting';

    public const NOTIFIED = 'notified';

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    /** চাওয়া পরিসর এর চেয়ে লম্বা নয় — "যেকোনো দিন" অপেক্ষা তালিকা নয় */
    public const MAX_RANGE_DAYS = 31;

    public function __construct(private readonly WaitlistStore $store, private readonly BookingEngine $booking) {}

    /**
     * ডেস্ক থেকে যোগ।
     *
     * @return int সারির id
     */
    public function add(int $branchId, ?int $customerId, int $serviceId, ?int $professionalId, CarbonImmutable $from, CarbonImmutable $to, ?int $by, ?string $note = null): int
    {
        if ($customerId === null) {
            throw new WaitlistRefused('no_customer', 'phone');
        }
        if ($to->lessThanOrEqualTo($from)) {
            throw new WaitlistRefused('bad_range', 'wanted_to');
        }
        if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw new WaitlistRefused('range_too_long', 'wanted_to');
        }
        if ($to->isPast()) {
            throw new WaitlistRefused('in_the_past', 'wanted_to');
        }

        return $this->store->create([
            'branch_id' => $branchId, 'customer_id' => $customerId, 'service_id' => $serviceId, 'professional_id' => $professionalId,
            'wanted_from' => $from->utc()->format('Y-m-d H:i:s'), 'wanted_to' => $to->utc()->format('Y-m-d H:i:s'), 'state' => self::WAITING, 'created_by' => $by, 'note' => $note,
        ]);
    }

    /**
     * ঘর খালি — প্রথম মিলে-যাওয়া জনকে খবর।
     *
     * @return int|null যাঁকে খবর গেল (সারির id), কেউ না মিললে null
     */
    public function slotFreed(int $bookingId): ?int
    {
        $slot = $this->store->freedSlot($bookingId);
        if ($slot === null || $slot['from']->isPast()) {
            return null;
        }

        foreach ($this->store->waiting($slot['branch_id'], $slot['from'], $slot['to']) as $entry) {
            $line = self::match($entry, $slot);
            if ($line === null) {
                continue;
            }
            $told = DB::transaction(function () use ($entry, $slot, $line): bool {
                $locked = $this->store->lockedFind((int) $entry['id']);
                if ($locked === null || ! in_array($locked['state'], [self::WAITING, self::NOTIFIED], true)) {
                    return false;
                }
                if (! $this->store->recordOffer((int) $entry['id'], $slot, $line['professional_id'])) {
                    return false;
                }
                $this->store->update((int) $entry['id'], ['state' => self::NOTIFIED, 'notified_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s')]);

                return true;
            });
            if ($told) {
                $this->store->announce($entry, $slot);

                return (int) $entry['id'];
            }
        }

        return null;
    }

    /**
     * অপেক্ষা থেকে এক ক্লিকে বুকিং।
     *
     * @return int বুকিংয়ের id
     */
    public function book(int $entryId, int $companyId, CarbonImmutable $startsAt, ?int $professionalId, ?int $by): int
    {
        return DB::transaction(function () use ($entryId, $companyId, $startsAt, $professionalId, $by): int {
            $entry = $this->store->lockedFind($entryId);
            if ($entry === null) {
                throw new WaitlistRefused('gone');
            }
            if (! in_array($entry['state'], [self::WAITING, self::NOTIFIED], true)) {
                throw new WaitlistRefused('not_waiting');
            }
            try {
                $id = $this->booking->book(new BookingRequest(
                    companyId: $companyId,
                    branchId: (int) $entry['branch_id'],
                    customerId: (int) $entry['customer_id'],
                    channel: 'desk',
                    startsAt: $startsAt->utc(),
                    lines: [['service_id' => (int) $entry['service_id'], 'professional_id' => $professionalId ?? ($entry['professional_id'] !== null ? (int) $entry['professional_id'] : null)]],
                    createdBy: $by,
                ), 'waitlist:'.$entryId);
            } catch (SlotTaken) {
                throw new WaitlistRefused('slot_taken', 'starts_at');
            }
            $this->store->update($entryId, ['state' => self::BOOKED, 'appointment_id' => $id]);

            return $id;
        });
    }

    public function cancel(int $entryId): void
    {
        DB::transaction(function () use ($entryId): void {
            $entry = $this->store->lockedFind($entryId);
            if ($entry === null || ! in_array($entry['state'], [self::WAITING, self::NOTIFIED], true)) {
                throw new WaitlistRefused('not_waiting');
            }
            $this->store->update($entryId, ['state' => self::CANCELLED]);
        });
    }

    /**
     * এই জনের সাথে ঘরের কোন লাইন মেলে — সেবা এক, কর্মী পছন্দ থাকলে সেই কর্মী, আর পুরো ঘর চাওয়া পরিসরের ভেতরে।
     *
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>  $slot
     * @return array{service_id: int, professional_id: ?int}|null
     */
    public static function match(array $entry, array $slot): ?array
    {
        $from = CarbonImmutable::parse((string) $entry['wanted_from'], 'UTC');
        $to = CarbonImmutable::parse((string) $entry['wanted_to'], 'UTC');
        if ($slot['from']->lessThan($from) || $slot['to']->greaterThan($to)) {
            return null;
        }
        foreach ($slot['lines'] as $line) {
            if ((int) $line['service_id'] !== (int) $entry['service_id']) {
                continue;
            }
            if ($entry['professional_id'] !== null && (int) $entry['professional_id'] !== (int) ($line['professional_id'] ?? 0)) {
                continue;
            }

            return $line;
        }

        return null;
    }
}
