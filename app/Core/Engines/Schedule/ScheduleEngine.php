<?php

declare(strict_types=1);

namespace App\Core\Engines\Schedule;

use App\Core\Engines\Schedule\Contracts\WorkingTimeSource;
use Carbon\CarbonImmutable;

/**
 * ⭐ সময়সূচি ইঞ্জিন — "কে কখন কাজ করতে পারেন", এক জায়গায় (মালিক, ১৯ ডিসেম্বর ২০২৬: সব ইঞ্জিন দিয়ে, কেন্দ্র থেকে)।
 *
 * ⓘ বুকিং, ওয়াক-ইনের অপেক্ষার হিসাব, রোস্টারের পর্দা আর কর্মীর ফোন — সবাই এটা ডাকে; কেউ নিজে শিফট থেকে সময় কাটে না।
 * ⓘ জানালার হিসাব খাঁটি গণিত (intersect) — ডাটা আসে [[WorkingTimeSource]] থেকে।
 */
final class ScheduleEngine
{
    public function __construct(private readonly WorkingTimeSource $source) {}

    /**
     * কর্মী এই দিনে এই শাখায় যখন কাজ করতে পারেন: শাখা খোলা ∩ কর্মীর শিফট (বিরতি/ছুটি বাদ)।
     *
     * @return list<array{0:CarbonImmutable,1:CarbonImmutable}>
     */
    public function workable(int $professionalId, int $branchId, CarbonImmutable $day): array
    {
        return self::intersect(
            $this->source->branchOpen($branchId, $day),
            $this->source->professionalWindows($professionalId, $branchId, $day),
        );
    }

    /** @return list<array{0:CarbonImmutable,1:CarbonImmutable}> */
    public function branchOpen(int $branchId, CarbonImmutable $day): array
    {
        return $this->source->branchOpen($branchId, $day);
    }

    /** জানালাটা পুরোপুরি কাজের সময়ের ভেতরে কি না। */
    public function covers(int $professionalId, int $branchId, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        // ⛔ $from UTC-তে; শাখার স্থানীয় তারিখ আগের/পরের দিন হতে পারে — জানালাগুলো আসল মুহূর্ত, তাই তিন দিনই দেখা (Tab2-র review)
        $day = $from->utc()->startOfDay();
        foreach ([$day->subDay(), $day, $day->addDay()] as $d) {
            foreach ($this->workable($professionalId, $branchId, $d) as [$a, $b]) {
                if ($a <= $from && $to <= $b) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * দুই জানালা-তালিকার ছেদ।
     *
     * @param  list<array{0:CarbonImmutable,1:CarbonImmutable}>  $a
     * @param  list<array{0:CarbonImmutable,1:CarbonImmutable}>  $b
     * @return list<array{0:CarbonImmutable,1:CarbonImmutable}>
     */
    public static function intersect(array $a, array $b): array
    {
        $out = [];

        foreach ($a as [$a0, $a1]) {
            foreach ($b as [$b0, $b1]) {
                $from = $a0 > $b0 ? $a0 : $b0;
                $to = $a1 < $b1 ? $a1 : $b1;

                if ($from < $to) {
                    $out[] = [$from, $to];
                }
            }
        }

        usort($out, fn (array $x, array $y): int => $x[0] <=> $y[0]);

        return $out;
    }
}
