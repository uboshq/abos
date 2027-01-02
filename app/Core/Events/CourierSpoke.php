<?php

declare(strict_types=1);

namespace App\Core\Events;

/**
 * ⭐ কুরিয়ার এমন একটা পার্সেলের খবর দিল যা ইঞ্জিনের মালিকের নিজের নয় (২ জানুয়ারি ২০২৭) — যার পার্সেল সে শোনে।
 * ⛔ খবরের ধাপ এখানে নেই: শ্রোতা কুরিয়ারের সার্ভারে নিজে জিজ্ঞেস করে ([[\App\Core\Contracts\ParcelCouriers::track()]])।
 */
final class CourierSpoke extends DomainEvent
{
    public static function about(int $companyId, int $courierId, string $consignment): self
    {
        return new self(publicId: $consignment, payload: ['courier_id' => $courierId, 'consignment' => $consignment], companyId: $companyId);
    }
}
