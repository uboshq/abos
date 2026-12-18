<?php

declare(strict_types=1);

namespace App\Core\Engines\Kiosk\Contracts;

/**
 * ⭐ নিজে চেক-ইনের ([[\App\Core\Engines\Kiosk\KioskEngine]]) ডাটা-দরজা — মডিউল লেখে (বিউটিতে BeautyKioskStore), module.php-র 'bindings'-এ বাঁধা।
 */
interface KioskStore
{
    /**
     * এই শাখায় আজকের (শাখার দিনে) এই ফোনের বুকিং — এখনো না-আসাটা আগে, তারপর সবচেয়ে কাছের সময়; না থাকলে null।
     * ⓘ খোঁজে শুধু — নতুন গ্রাহক তৈরি করে না।
     *
     * @return array{id: int, state: string, customer_id: ?int}|null
     */
    public function todaysBooking(int $branchId, string $phone): ?array;

    /** @return list<int> এই বুকিংয়ের সেবাগুলোর বাধ্যতামূলক সম্মতি-ফর্ম */
    public function requiredForms(int $bookingId): array;

    /** এই বুকিং আর ফর্মের আগে খোলা, এখনো সই-না-হওয়া সম্মতি — থাকলে সেটাই আবার (দ্বিতীয় সম্মতি নয়) */
    public function unsignedConsent(int $bookingId, int $formId): ?int;

    /** কর্মীর কাছে খবর — বুকিংয়ের অতিথি এলেন ($bookingId), নয়তো নতুন ওয়াক-ইন টোকেন ($ticketId) */
    public function tell(int $branchId, ?int $bookingId, ?int $ticketId): void;
}
