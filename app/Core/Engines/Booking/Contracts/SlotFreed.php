<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking\Contracts;

/**
 * ⭐ বুকিং বাতিল বা "আসেননি" হলে ঘর খালি — [[\App\Core\Engines\Booking\BookingFlow]] ট্রানজ্যাকশন পাকাপাকি জমা হওয়ার পরে ডাকে।
 *
 * ⓘ বিউটিতে: অপেক্ষার তালিকার প্রথম মিলে-যাওয়া জনকে SMS ([[\App\Core\Engines\Waitlist\WaitlistEngine]], abos-64)।
 * ⓘ এখানে ভুল হলে বাতিল ফেরত যায় না — বাতিল আগেই জমা; ভুলটা লগে যায়।
 */
interface SlotFreed
{
    public function freed(int $bookingId): void;
}
