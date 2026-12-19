<?php

declare(strict_types=1);

namespace App\Core\Engines\Rota\Contracts;

use Carbon\CarbonImmutable;

/**
 * ⭐ রোস্টার ইঞ্জিনের ডাটা-দরজা — শিফট মডিউলে (বিউটি: CO-র bw_shifts; ছুটি HR থেকে)। সময় শাখার স্থানীয় "H:i", তারিখ "Y-m-d"।
 */
interface RotaStore
{
    /** কর্মীর ওই দিনের সব শিফট, যেকোনো শাখায়। @return list<array{branch_id: int, start: string, end: string}> */
    public function shiftsOn(int $professionalId, string $date): array;

    /** এক কর্মী-শাখা-দিনে একটাই শিফট — থাকলে বদলায়, নইলে নতুন। @param list<array{0: string, 1: string}> $breaks */
    public function save(int $professionalId, int $branchId, string $date, string $start, string $end, array $breaks, ?int $by): void;

    public function delete(int $professionalId, int $branchId, string $date): bool;

    /** অনুমোদিত ছুটি সেদিন (HR)। */
    public function onLeave(int $professionalId, string $date): bool;

    /** সেদিন ওই শাখায় কর্মীর চালু বুকিং কয়টা পড়ে [start, end]-এর বাইরে (null = পুরো দিন)। */
    /** @param list<array{0: string, 1: string}> $breaks বিরতি (H:i) — বিরতির ভেতরে পড়া বুকিংও গোনা হয় */
    public function bookingsOutside(int $professionalId, int $branchId, string $date, ?string $start, ?string $end, array $breaks = []): int;

    /** শাখার এক সময়ের সব শিফট। @return list<array{professional_id: int, date: string, start: string, end: string, breaks: list<array{0: string, 1: string}>}> */
    public function shiftsBetween(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** শাখার কর্মী (মূল শাখা, শাখার তালিকা, বা এই সময়ে এখানে শিফট)। @return list<array{id: int, name: string, home_branch_id: ?int}> */
    public function people(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array;
}
