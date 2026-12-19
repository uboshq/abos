<?php

namespace App\Modules\Beauty\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * ⭐ বিউটির তালিকার সাজানো আর তারিখের পরিসর — কন্ট্রোলারগুলোর ভাগের অংশ; প্যানেল [[BeautyListFilters]]-এ।
 */
final class BeautyLists
{
    /**
     * সাজানো — প্রথমটা ডিফল্ট; অজানা মান নীরবে ডিফল্টে ফেরে ([[SortsLists]]-এর একই নিয়ম)
     *
     * @param  array<string, callable(Builder): mixed>  $sorts
     */
    public static function sort(Builder $query, Request $request, array $sorts): string
    {
        $chosen = (string) $request->query('sort', '');
        if (! array_key_exists($chosen, $sorts)) {
            $chosen = (string) array_key_first($sorts);
        }
        $sorts[$chosen]($query);

        return $chosen;
    }

    /**
     * তালিকার কাগজে-লেখা সারি (কোয়েরি নয়) — তারিখের পরিসর পড়া, উল্টো হলে সোজা করা
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function range(Request $request): array
    {
        $day = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $from = $day($request->query('from'));
        $to = $day($request->query('to'));
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
