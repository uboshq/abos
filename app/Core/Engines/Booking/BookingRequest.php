<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking;

use Carbon\CarbonImmutable;

/**
 * ⭐ একটা বুকিংয়ের অনুরোধ — যেকোনো পথ থেকে (ডেস্ক, ফোন, ওয়েব, অ্যাপ, ওয়াক-ইন, গুগল) একই আকারে।
 *
 * `lines` একটার পর একটা চলে; `parallel` হলে সব লাইন একই সময়ে শুরু (দুই কর্মী একসাথে, দলের বুকিং);
 * `sameRoom` হলে একসাথে-চলা লাইনগুলো একটাই রুমে (কাপল/স্পা)।
 */
final class BookingRequest
{
    /**
     * @param  list<array{service_id:int, variant_id?:int|null, professional_id?:int|null}>  $lines
     */
    public function __construct(
        public readonly int $companyId,
        public readonly int $branchId,
        public readonly ?int $customerId,
        public readonly string $channel,
        public readonly CarbonImmutable $startsAt,
        public readonly array $lines,
        public readonly bool $parallel = false,
        public readonly ?int $createdBy = null,
        public readonly ?string $notes = null,
        public readonly ?CarbonImmutable $holdUntil = null,
        public readonly bool $sameRoom = false,
    ) {}
}
