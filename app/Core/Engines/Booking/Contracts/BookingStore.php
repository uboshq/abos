<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking\Contracts;

use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\PlacedLine;
use Carbon\CarbonImmutable;

/**
 * ⭐ বুকিং ইঞ্জিনের ডাটা-দরজা — ইঞ্জিন Core-এ, টেবিল মডিউলে (বিউটি: bw_*)। ইঞ্জিন কোনো মডিউলের নাম জানে না।
 * মডিউল `module.php`-র `bindings`-এ নিজের বাস্তবায়ন দেয় (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু, সেন্ট্রালি")।
 *
 * ⓘ সময় সবসময় UTC; ঘর (cell) = `BookingEngine::CELL` মিনিট।
 */
interface BookingStore
{
    /**
     * সেবার আকার: প্রস্তুতি/কাজ/অপেক্ষা/পরিষ্কারের টুকরো ([শুরুর মিনিট, দৈর্ঘ্য, কর্মী লাগে কি না]), মোট মিনিট,
     * কোন রিসোর্সের ধরন কয়টা লাগে, আর লাইনের দাম।
     *
     * @return array{segments: list<array{0:int,1:int,2:bool}>, total: int, needs: array<int,int>, price: string}
     */
    public function shape(int $serviceId, ?int $variantId): array;

    /**
     * লাইনের আসল দাম — কে করছেন জানার পরে: কর্মীর স্তর (জুনিয়র/সিনিয়র/মাস্টার), শাখা আর ব্র্যান্ডের দাম ধরে
     * (পরিকল্পনা §13 সারি 50)। কর্মী ছাড়া লাইন (শুধু রুম) পায় শাখার দাম।
     */
    public function linePrice(int $serviceId, ?int $variantId, int $branchId, ?int $professionalId): string;

    /** এই শাখায় এই দিনে এই সেবা দিতে পারেন এমন কর্মী (দক্ষতা ≥ সেবার দাবি, শাখায় আছেন), পছন্দের ক্রমে। @return list<int> */
    public function candidates(int $branchId, int $serviceId, CarbonImmutable $day): array;

    /** শাখার এই ধরনের চালু রিসোর্স (চেয়ার/রুম/যন্ত্র)। @return list<int> */
    public function resources(int $branchId, int $resourceTypeId): array;

    /** রিসোর্সে একসাথে কতজন (কাপল রুম = ২)। */
    public function capacity(int $resourceId): int;

    /**
     * ধরা ঘর — "holder:id" → [ঘরের সংখ্যা => true]। মেয়াদ পেরোনো অনলাইন-ধরা বাদ।
     *
     * @param  list<int>  $ids
     * @return array<string, array<int, true>>
     */
    public function takenCells(int $branchId, string $holder, array $ids, CarbonImmutable $from, CarbonImmutable $to): array;

    /** একই চাবিতে আগে বুক হয়ে থাকলে সেই বুকিংয়ের id। */
    public function findByIdempotencyKey(int $branchId, string $key): ?int;

    /** শাখার সারি তালা — একই শাখার বুকিং একটার পর একটা (দেয়ালের প্রথম স্তর)। */
    public function lockBranch(int $branchId): void;

    /**
     * বুকিং, লাইন আর প্রতিটা ধরা ঘর লেখা। ঘরের unique সূচি ভাঙলে ডাটাবেসের ত্রুটি উপরে যায় — ইঞ্জিন সেটাকে SlotTaken বানায়।
     *
     * @param  list<PlacedLine>  $lines
     */
    public function persist(BookingRequest $request, array $lines, string $idempotencyKey): int;

    /** বুকিংয়ের এখনকার অবস্থা — সারি তালাসহ (একই বুকিং দুজনে একসাথে বদলাতে না পারেন)। */
    public function lockedState(int $bookingId): string;

    /** অবস্থা বদল আর তার ইতিহাসের সারি — একসাথে। */
    public function writeState(int $bookingId, string $from, string $to, ?int $by, ?string $reason): void;

    /** বাতিল/আসেননি হলে ধরা ঘর ছেড়ে দেওয়া, যাতে অন্য কেউ সময়টা নিতে পারেন। */
    public function releaseHolds(int $bookingId): void;

    /** অনলাইনের ১০ মিনিটের ধরা পাকা করা (জমা/কোড পেরোলে) — ঘরের মেয়াদ মুছে যায়। */
    public function confirmHolds(int $bookingId): void;
}
