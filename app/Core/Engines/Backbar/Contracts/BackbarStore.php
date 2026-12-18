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


    /**
     * ওয়াক-ইন টোকেনের সেবা — বিল থাকলে বিলের সেবা-লাইন (প্রতিটা একক একটা), না হলে টোকেনে লেখা সেবার নাম মিলিয়ে।
     *
     * @return list<array{line_id: null, ticket_id: int, seq: int, service_id: int, branch_id: int, appointment_id: null}>
     */
    public function ticketLines(int $ticketId): array;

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

    /** বিল ফেরত: যেসব লাইন ফিরল (বুকিংয়ের লাইন, বা টোকেন আর তার ক্রম) @return list<array{line_id: ?int, ticket_id: ?int, seq: ?int}> */
    public function returnedLines(int $salesReturnId): array;

    /** একটা লাইনের বের-হওয়া মাল মজুদে ফেরত (উল্টো সারি) @param array{line_id: ?int, ticket_id: ?int, seq: ?int} $key @return int কয়টা সারি */
    public function giveBack(array $key): int;
}
