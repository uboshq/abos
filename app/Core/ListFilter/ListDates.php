<?php

declare(strict_types=1);

namespace App\Core\ListFilter;

use Carbon\CarbonImmutable;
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
        return self::within($query, $column, self::day($request->query('from')), self::day($request->query('to')));
    }

    /**
     * ⭐ দুই দিনের মাঝে (দুই দিনই ভিতরে), সূচক ধরে — `date(কলাম)` নয় (নিরীক্ষা §৫; ৩০ ডিসেম্বর ২০২৬)।
     *
     * ⓘ শেষ সীমা "পরের দিনের আগে", তাই কলাম `date` হোক বা `datetime`, শেষ দিনের রাত ১১:৫৯-ও ভিতরে — `<= '২০২৬-১২-৩০'` লিখলে
     * `datetime`-এ শেষ দিনটা পুরো বাদ যেত।
     */
    public static function within(BuilderContract $query, string $column, ?string $from, ?string $to): BuilderContract
    {
        if ($from !== null) {
            $query->where($column, '>=', CarbonImmutable::parse($from)->toDateString());
        }
        if ($to !== null) {
            $query->where($column, '<', CarbonImmutable::parse($to)->addDay()->toDateString());
        }

        return $query;
    }

    /**
     * ঠিকানার দুই দিন (Y-m-d) — যে তালিকার সারি কোয়েরি নয়, হিসাব (যেমন কার শেষ লগইন কবে), সে নিজে ছাঁকে।
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function range(Request $request): array
    {
        return [self::day($request->query('from')), self::day($request->query('to'))];
    }

    private static function day(mixed $raw): ?string
    {
        $raw = is_string($raw) ? trim($raw) : '';
        // ⓘ পর্দার ক্যালেন্ডার dd-mm-yyyy লিখতে পারে
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m) === 1) {
            $raw = $m[3].'-'.$m[2].'-'.$m[1];
        }

        // ⓘ ৩১ ফেব্রুয়ারির মতো নেই এমন দিনও উপেক্ষা
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $raw : null;
    }
}
