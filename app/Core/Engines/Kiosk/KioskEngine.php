<?php

declare(strict_types=1);

namespace App\Core\Engines\Kiosk;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Engines\Consent\ConsentRefused;
use App\Core\Engines\Kiosk\Contracts\KioskStore;
use App\Core\Engines\Queue\QueueEngine;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ শাখার ট্যাবলেটে নিজে চেক-ইন (কিয়স্ক; abos-64): গ্রাহক ফোন নম্বর দেন —
 *   · আজকের বুকিং মিললে → "এসেছেন" (কেবল [[BookingFlow::move()]]), বাকি থাকা বাধ্যতামূলক সম্মতি-ফর্ম খোলে ([[ConsentEngine]]);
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

    /**
     * @param  list<string>  $services  ওয়াক-ইনে গ্রাহকের লেখা সেবা (ঐচ্ছিক)
     * @return array{kind: string, booking_id: ?int, ticket_id: ?int, consent_id: ?int}
     */
    public function checkIn(int $branchId, string $phone, ?string $name = null, array $services = []): array
    {
        $phone = QueueEngine::phone($phone);
        if ($phone === null) {
            throw new KioskRefused('phone');
        }

        $booking = $this->store->todaysBooking($branchId, $phone);
        if ($booking === null) {
            $ticket = $this->queue->issue($branchId, ['name' => filled($name) ? $name : $phone, 'phone' => $phone, 'services' => $services], 'kiosk');
            $this->tellLater($branchId, null, $ticket);

            return ['kind' => self::TICKET, 'booking_id' => null, 'ticket_id' => $ticket, 'consent_id' => null];
        }

        $id = $booking['id'];
        $kind = self::ALREADY;
        if (in_array($booking['state'], [BookingFlow::REQUESTED, BookingFlow::CONFIRMED], true)) {
            DB::transaction(function () use ($id, $booking): void {
                if ($booking['state'] === BookingFlow::REQUESTED) {
                    $this->flow->move($id, BookingFlow::CONFIRMED, null, 'kiosk');
                }
                $this->flow->move($id, BookingFlow::ARRIVED, null, 'kiosk');
            });
            $kind = self::ARRIVED;
            $this->tellLater($branchId, $id, null);
        }

        return ['kind' => $kind, 'booking_id' => $id, 'ticket_id' => null, 'consent_id' => $this->consentFor($branchId, $id, $booking['customer_id'])];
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
