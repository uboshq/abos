<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ কুরিয়ারের ইঞ্জিন অন্য মডিউলকে ধার (২ জানুয়ারি ২০২৭) — সাধারণ চালানের পার্সেল ([[\App\Modules\Sales\Services\ChallanParcels]])।
 *
 * ⓘ চাবি আর চালক যার (কমার্স) তার কাছেই থাকে; যে ডাকে সে নিজের পার্সেলের সারি নিজে রাখে, ইঞ্জিন কিছু লেখে না।
 * ⓘ ধাপের শব্দ: booked, picked, in_transit, hold, delivered, partial, returned, cancelled; `null` = উত্তর নেই বা অচেনা।
 * ⓘ ইঞ্জিন না থাকলে বা বন্ধ থাকলে [[choices()]] খালি ([[\App\Core\Services\NoParcelCouriers]])।
 */
interface ParcelCouriers
{
    /** @return list<array{id: int, courier: string, name: string, cancels: bool}> চালু কুরিয়ার */
    public function choices(): array;

    /** @return array<int, string> কুরিয়ারের জোন, id → নাম */
    public function zones(): array;

    /** এলাকার নাম কোন জোনে — না মিললে null */
    public function zoneFor(?string $area): ?int;

    /** ⛔ এই বিক্রয় আদেশের পার্সেল ইঞ্জিনের মালিক নিজে পাঠায় (অনলাইন অর্ডার) — দ্বিতীয় পার্সেল নয় */
    public function shipsOrderItself(int $salesOrderId): bool;

    /**
     * ⛔ কুরিয়ার "না" বললে ValidationException; উত্তর হারালে ব্যতিক্রম নয়, `unsure` = true — পার্সেল হয়তো হয়ে গেছে।
     *
     * @param  array{invoice: string, name: string, phone: string, address: string, cod: string, weight_grams: int, note: ?string, items: int}  $parcel
     * @return array{unsure: bool, consignment: ?string, tracking: ?string, fee: ?string}
     */
    public function book(int $courierId, array $parcel, ?int $zoneId): array;

    /** আমাদের নম্বরের পার্সেল কুরিয়ারের কাছে আছে কি না; null = কুরিয়ার বলতে পারে না */
    public function has(int $courierId, string $invoice): ?bool;

    /** @return array{status: ?string, said: ?string, fee: ?string} */
    public function track(int $courierId, string $consignment, ?string $tracking): array;

    /** false = এই কুরিয়ারে কেবল তার পোর্টালে বাতিল হয়; কুরিয়ার "না" বললে ValidationException */
    public function askToCancel(int $courierId, string $consignment, ?string $tracking): bool;

    /** @return array{account_id: int, instrument: string}|null কুরিয়ারের তোলা টাকা কোন খাতে বসে — খাতটা এখানেই যাচাই করা, টাকা নিতে না পারলে ValidationException */
    public function moneyAccount(int $courierId): ?array;
}
