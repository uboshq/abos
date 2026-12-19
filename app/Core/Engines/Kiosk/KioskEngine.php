<?php

declare(strict_types=1);

namespace App\Core\Engines\Kiosk;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Engines\Consent\ConsentRefused;
use App\Core\Engines\Kiosk\Contracts\KioskStore;
use App\Core\Engines\Queue\QueueEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ শাখার ট্যাবলেটে নিজে চেক-ইন (কিয়স্ক; abos-64): গ্রাহক ফোন নম্বর দেন —
 *   · কাছের সময়ের বুকিং মিললে ([[find()]]) গ্রাহক নিজেরটা বাছেন → "এসেছেন" ([[arrive()]], কেবল [[BookingFlow::move()]]),
 *     বাকি থাকা বাধ্যতামূলক সম্মতি-ফর্ম খোলে ([[ConsentEngine]]);
 *   · বুকিং না থাকলে → ওয়াক-ইন টোকেন ([[QueueEngine::issue()]], উৎস "kiosk", ফোনপ্রতি দিনের সীমা সেখানেই);
 *   · দুই ক্ষেত্রেই কর্মীর কাছে খবর ([[KioskStore::tell()]]), জমা হওয়ার পরে — খবরের ভুলে চেক-ইন থামে না।
 *
 * ⓘ ইঞ্জিন কোনো মডিউলের নাম জানে না; বুকিং খোঁজা, ফর্মের তালিকা আর খবর KioskStore দিয়ে।
 * ⓘ আগেই এসে গেছেন (arrived/in_service) → আবার সরানো নয়, কেবল ফর্ম বাকি থাকলে সেটা।
 */
final class KioskEngine
{
    public const ARRIVED = 'arrived';

    public const ALREADY = 'already';

    public const TICKET = 'ticket';

    public function __construct(
        private readonly KioskStore $store,
        private readonly BookingFlow $flow,
        private readonly QueueEngine $queue,
        private readonly ConsentEngine $consent,
    ) {}

    /** কত মিনিট আগের বুকিং ধরা যায় (সামনে) */
    public const AHEAD_MIN = 60;

    /** শুরু হয়ে গেছে, কত মিনিট পর্যন্ত */
    public const LATE_MIN = 15;

    /**
     * ⭐ ধাপ 1 — এই শাখার এই ফোনের বুকিং, যার শুরু এখন থেকে [[AHEAD_MIN]] মিনিটের মধ্যে বা [[LATE_MIN]] মিনিট আগে (CO, 19 ডিসেম্বর 2026)।
     *   কিছু বদলায় না — গ্রাহক তালিকা থেকে "হ্যাঁ, আমি" চাপলে তবেই [[arrive()]]। আগে যেকোনো ফোনে আজকের যেকোনো বুকিং
     *   "এসেছেন" হয়ে যেত (Tab3-এর review)।
     *
     * @return list<array{id: int, state: string, customer_id: ?int, name: ?string, starts_at: CarbonImmutable}>
     */
    public function find(int $branchId, string $phone, ?CarbonImmutable $now = null): array
    {
        $phone = QueueEngine::phone($phone);
        if ($phone === null) {
            throw new KioskRefused('phone');
        }
        $now = ($now ?? CarbonImmutable::now())->utc();

        return $this->store->bookingsNear($branchId, $phone, $now->subMinutes(self::LATE_MIN), $now->addMinutes(self::AHEAD_MIN));
    }

    /**
     * ⭐ ধাপ 2 — গ্রাহক নিজের বুকিং বাছলেন: "এসেছেন" (কেবল [[BookingFlow::move()]]), বাকি সম্মতি-ফর্ম খোলে, কর্মীর কাছে খবর।
     *   আগেই এসে গেছেন → আবার সরানো নয়। ⓘ $bookingId আসে [[find()]]-এর তালিকা থেকে (ডাকার দিক রাখে), তবু শাখা আর অবস্থা আবার দেখা।
     *
     * @return array{kind: string, booking_id: ?int, ticket_id: ?int, consent_id: ?int}
     */
    public function arrive(int $branchId, int $bookingId): array
    {
        $booking = $this->store->booking($bookingId);
        if ($booking === null || $booking['branch_id'] !== $branchId) {
            throw new KioskRefused('gone');
        }
        $kind = self::ALREADY;
        if (in_array($booking['state'], [BookingFlow::REQUESTED, BookingFlow::CONFIRMED], true)) {
            DB::transaction(function () use ($bookingId, $booking): void {
                if ($booking['state'] === BookingFlow::REQUESTED) {
                    $this->flow->move($bookingId, BookingFlow::CONFIRMED, null, 'kiosk');
                }
                $this->flow->move($bookingId, BookingFlow::ARRIVED, null, 'kiosk');
            });
            $kind = self::ARRIVED;
            $this->tellLater($branchId, $bookingId, null);
        } elseif (! in_array($booking['state'], [BookingFlow::ARRIVED, BookingFlow::IN_SERVICE], true)) {
            throw new KioskRefused('gone');
        }

        return ['kind' => $kind, 'booking_id' => $bookingId, 'ticket_id' => null, 'consent_id' => $this->consentFor($branchId, $bookingId, $booking['customer_id'])];
    }

    /**
     * ⭐ বুকিং নেই (বা গ্রাহক নিজেরটা পাননি) → ওয়াক-ইন টোকেন ([[QueueEngine::issue()]], উৎস "kiosk", ফোনপ্রতি দিনের সীমা সেখানেই)।
     *
     * @param  list<string>  $services
     * @return array{kind: string, booking_id: ?int, ticket_id: ?int, consent_id: ?int}
     */
    public function walkIn(int $branchId, string $phone, ?string $name = null, array $services = []): array
    {
        $phone = QueueEngine::phone($phone);
        if ($phone === null) {
            throw new KioskRefused('phone');
        }
        $ticket = $this->queue->issue($branchId, ['name' => filled($name) ? $name : $phone, 'phone' => $phone, 'services' => $services], 'kiosk');
        $this->tellLater($branchId, null, $ticket);

        return ['kind' => self::TICKET, 'booking_id' => null, 'ticket_id' => $ticket, 'consent_id' => null];
    }

    /** বাকি থাকা প্রথম বাধ্যতামূলক ফর্ম — আগে খোলা সই-না-হওয়াটা, নইলে নতুন (ফোন ছাড়া: গ্রাহক ট্যাবলেটেই পূরণ করেন, SMS নয়) */
    private function consentFor(int $branchId, int $bookingId, ?int $customerId): ?int
    {
        $missing = $this->consent->missingBeforeStart($bookingId, $this->store->requiredForms($bookingId));
        if ($missing === []) {
            return null;
        }
        $formId = (int) $missing[0];

        try {
            return $this->store->unsignedConsent($bookingId, $formId)
                ?? $this->consent->open($formId, ['branch_id' => $branchId, 'customer_id' => $customerId, 'booking_id' => $bookingId]);
        } catch (ConsentRefused) {
            return null; // ফর্ম বন্ধ — চেক-ইন থামে না, ডেস্ক দেখবে
        }
    }

    private function tellLater(int $branchId, ?int $bookingId, ?int $ticketId): void
    {
        DB::afterCommit(function () use ($branchId, $bookingId, $ticketId): void {
            try {
                $this->store->tell($branchId, $bookingId, $ticketId);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
