<?php

declare(strict_types=1);

namespace App\Core\ListFilter;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Http\Request;

/**
 * ⭐ তালিকার "তারিখ থেকে–পর্যন্ত" — যে তালিকার প্যানেল খালি ছিল, এক লাইনে ছাঁকনি (মালিক, ২১ ডিসেম্বর ২০২৬: "যেখানে যা যা ফিল্টার
 * করার দরকার"; সব-তালিকার পরীক্ষায় ৬৬টা খালি প্যানেল)।
 *
 * <p>পর্দায় [[Facets::dates()]] (`from` / `to`, ক্যালেন্ডারের ঘর), কন্ট্রোলারে [[narrow()]] — কাগজ যেদিন তৈরি (`created_at`), বা
 *   নিজের তারিখের ঘর থাকলে সেটা। ⓘ ভুল লেখা তারিখ চুপচাপ উপেক্ষা — তালিকা ভাঙে না।
 */
final class ListDates
{
    public static function narrow(BuilderContract $query, Request $request, string $column = 'created_at'): BuilderContract
    {
        $from = self::day($request->query('from'));
        $to = self::day($request->query('to'));

        if ($from !== null) {
            $query->whereDate($column, '>=', $from);
        }
        if ($to !== null) {
            $query->whereDate($column, '<=', $to);
        }

        return $query;
    }

    private static function day(mixed $raw): ?string
    {
        $raw = is_string($raw) ? trim($raw) : '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }
        // ⓘ পর্দার ক্যালেন্ডার dd-mm-yyyy লিখতে পারে
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m) === 1) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }

        return null;
    }
}
