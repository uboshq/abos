<?php

declare(strict_types=1);

namespace App\Core\Engines\Retention\Contracts;

use App\Core\Engines\Retention\Nudge;
use Carbon\CarbonImmutable;

/**
 * ⭐ গ্রাহক ধরে রাখার ইঞ্জিনের উৎস — কাকে কখন কী বলা হবে মডিউল জানে, পাঠানো আর পাহারা ইঞ্জিনের ([[\App\Core\Engines\Retention\RetentionEngine]])।
 *   মডিউল নিজের module.php-র 'bindings'-এ নিজের উৎস বসায়।
 */
interface RetentionSource
{
    /** এই ধরনের নিজে-চলা তাগিদ কোম্পানি চালু করেছে কি না — ⛔ ডিফল্ট বন্ধ (মালিক চালু না করলে গ্রাহককে কিছু যায় না) */
    public function on(string $kind): bool;

    /** @return list<Nudge> এখন যাদের পাওয়ার কথা — বড়জোর `$limit`টা */
    public function candidates(string $kind, CarbonImmutable $now, int $limit): array;

    /** বিজ্ঞাপনের SMS-এ গ্রাহকের সম্মতি আছে কি না (শেষ মত) */
    public function mayPromote(int $customerId): bool;

    /** এই চাবিতে আগে কিছু লেখা হয়েছে কি না (পাঠানো বা বাদ) */
    public function done(string $key): bool;

    /** ফল লেখা — `sent` (সঙ্গে SMS-সারির id), `no_consent`, `no_phone`; চাবিতে একবারই */
    public function record(Nudge $nudge, string $outcome, ?int $smsId): void;
}
