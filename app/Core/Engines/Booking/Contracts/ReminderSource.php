<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking\Contracts;

use Carbon\CarbonImmutable;

/**
 * ⭐ বুকিংয়ের আগের মনে-করানো SMS-এর দরজা — ইঞ্জিন ([[BookingRemind]]) কোনো মডিউলের নাম জানে না;
 * যে মডিউলের বুকিং আছে সে এটা বাঁধে (module.php `bindings`)।
 */
interface ReminderSource
{
    /**
     * ⓘ এখনকার কোম্পানির যেসব পাকা বুকিং $now থেকে নিজের "কত ঘণ্টা আগে" সেটিংয়ের ভেতরে পড়েছে, আর আগে মনে করানো হয়নি।
     *
     * @return list<array{id: int, phone: string, body: string}>
     */
    public function due(CarbonImmutable $now): array;

    /** ⛔ একবারই — পাঠানোর সারিতে ওঠার সঙ্গে সঙ্গে দাগ; আগেই কেউ দাগ দিয়ে থাকলে false */
    public function markReminded(int $id, CarbonImmutable $at): bool;
}
