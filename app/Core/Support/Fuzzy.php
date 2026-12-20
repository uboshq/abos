<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ বানান ভুলেও কাছাকাছি — "আপনি কি এগুলো খুঁজছিলেন?" (মালিক, ২১ ডিসেম্বর ২০২৬); পর্দার [[fuzzy.js]]-এর হুবহু নিয়ম।
 *
 * <p>লেখার প্রতিটা শব্দ নামের সবচেয়ে কাছের শব্দের সাথে (অক্ষর ধরে দূরত্ব, শব্দের দৈর্ঘ্যের অনুপাতে); গড় মিল ০.৬ বা বেশি হলে।
 */
final class Fuzzy
{
    /**
     * @param  iterable<int|string, string>  $names  id → নাম
     * @return list<int|string> সবচেয়ে কাছেরগুলোর id
     */
    public static function nearest(string $term, iterable $names, int $n = 5, float $floor = 0.6): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 3) {
            return [];
        }

        $scores = [];
        foreach ($names as $id => $name) {
            $s = self::closeness($term, (string) $name);
            if ($s >= $floor) {
                $scores[$id] = $s;
            }
        }
        arsort($scores);

        return array_slice(array_keys($scores), 0, $n);
    }

    public static function closeness(string $term, string $name): float
    {
        $typed = self::words($term);
        $have = self::words($name);
        if ($typed === [] || $have === []) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($typed as $t) {
            $best = 0.0;
            $tl = mb_strlen($t);
            foreach ($have as $h) {
                if ($tl >= 2 && str_starts_with($h, $t)) {
                    $best = 1.0;
                    break;
                }
                $cut = mb_substr($h, 0, max($tl, min(mb_strlen($h), $tl + 2)));
                $best = max($best, 1 - self::distance($t, $cut) / max($tl, 1));
            }
            $sum += $best;
        }

        return $sum / count($typed);
    }

    /** অক্ষর ধরে দূরত্ব — বাংলাতেও (মাল্টিবাইট) */
    public static function distance(string $a, string $b): int
    {
        $a = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $b = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prev = range(0, count($b));
        foreach ($a as $i => $ca) {
            $cur = [$i + 1];
            foreach ($b as $j => $cb) {
                $cur[$j + 1] = min($prev[$j + 1] + 1, $cur[$j] + 1, $prev[$j] + ($ca === $cb ? 0 : 1));
            }
            $prev = $cur;
        }

        return (int) end($prev);
    }

    /** @return list<string> */
    private static function words(string $s): array
    {
        return array_values(array_filter(preg_split('/[\s\-_\/(),.]+/u', mb_strtolower($s)) ?: [], fn ($w) => $w !== ''));
    }
}
