<?php

declare(strict_types=1);

namespace App\Core\Engines\Backbar\Contracts;

/**
 * ⭐ ব্যাকবারের মাল খরচের ডাটা-দরজা — [[\App\Core\Engines\Backbar\BackbarEngine]] কেবল এটা দিয়ে পড়ে-লেখে; মডিউল বাঁধে।
 */
interface BackbarStore
{
    /** বুকিংয়ের লাইন @return list<array{line_id: int, service_id: int, branch_id: int, appointment_id: int}> */
    public function lines(int $bookingId): array;

    /** সেবার রেসিপি @return list<array{product_id: int, qty: string, role: ?string}> */
    public function recipe(int $serviceId): array;

    /** বুকিংয়ে লেখা রঙের ফর্মুলার আসল গ্রাম @return array{colour: ?string, developer: ?string}|null */
    public function formulaGrams(int $bookingId): ?array;

    /**
     * একটা লাইনের একটা মাল মজুদ থেকে বের করা — একবারই; মজুদ কম হলে বের না করে "short" লেখে।
     *
     * @return string used | short | already
     */
    public function take(array $line, int $productId, string $qty, string $source): string;

    /** বিল ফেরত: এই বুকিংয়ের যেসব লাইন ফিরল (সেবা-পণ্য আর কয়টা) @return list<int> লাইনের id */
    public function returnedLines(int $salesReturnId): array;

    /** একটা লাইনের বের-হওয়া মাল মজুদে ফেরত (উল্টো সারি) @return int কয়টা সারি */
    public function giveBack(int $lineId): int;
}
