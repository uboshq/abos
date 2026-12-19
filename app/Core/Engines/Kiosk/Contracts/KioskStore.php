<?php

declare(strict_types=1);

namespace App\Core\Engines\Kiosk\Contracts;

/**
 * ⭐ নিজে চেক-ইনের ([[\App\Core\Engines\Kiosk\KioskEngine]]) ডাটা-দরজা — মডিউল লেখে (বিউটিতে BeautyKioskStore), module.php-র 'bindings'-এ বাঁধা।
 */
interface KioskStore
{
    /**
     * এই শাখায় এই ফোনের বুকিং, শুরু $from থেকে $to-র মধ্যে (UTC), অবস্থা requested/confirmed/arrived/in_service — সময়ের ক্রমে।
     * ⓘ খোঁজে শুধু — নতুন গ্রাহক তৈরি করে না।
     *
     * @return list<array{id: int, state: string, customer_id: ?int, name: ?string, starts_at: \Carbon\CarbonImmutable}>
     */
    public function bookingsNear(int $branchId, string $phone, \Carbon\CarbonImmutable $from, \Carbon\CarbonImmutable $to): array;

    /** @return array{id: int, state: string, customer_id: ?int, branch_id: int}|null */
    public function booking(int $bookingId): ?array;

    /** @return list<int> এই বুকিংয়ের সেবাগুলোর বাধ্যতামূলক সম্মতি-ফর্ম */
    public function requiredForms(int $bookingId): array;

    /** এই বুকিং আর ফর্মের আগে খোলা, এখনো সই-না-হওয়া সম্মতি — থাকলে সেটাই আবার (দ্বিতীয় সম্মতি নয়) */
    public function unsignedConsent(int $bookingId, int $formId): ?int;

    /** কর্মীর কাছে খবর — বুকিংয়ের অতিথি এলেন ($bookingId), নয়তো নতুন ওয়াক-ইন টোকেন ($ticketId) */
    public function tell(int $branchId, ?int $bookingId, ?int $ticketId): void;
}
