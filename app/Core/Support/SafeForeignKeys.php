<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ চলতি টেবিলে foreign key — কেবল যেখানে নিরাপদ (মালিকের বাকি-তালিকা, "নিরাপদ জায়গায় foreign key"; ২৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ একই মডিউলের ভেতরের জোড়াই কেবল: মডিউল একটা আরেকটাকে ছাড়া চলে, তাই মডিউল পেরোনো ঘরে key বসে না।
 * ⛔ ডেটা কখনো ছোঁয় না — মালিকহীন সারি থাকলে সেই জোড়া বাদ যায় আর লগে লেখা হয়; মাইগ্রেশন তাতে থামে না, সারিও মোছে না।
 */
final class SafeForeignKeys
{
    /** MySQL ও MariaDB — ER_NO_REFERENCED_ROW_2 */
    private const ROW_WITHOUT_A_PARENT = 1452;

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $links  [টেবিল, ঘর, মূল টেবিল]
     */
    public static function add(array $links): void
    {
        foreach ($links as [$table, $column, $parent]) {
            if (! Schema::hasTable($parent) || ! Schema::hasColumn($table, $column) || self::has($table, $column)) {
                continue;
            }

            try {
                // ⓘ সব সারির মালিক আছে কি না ডাটাবেস নিজেই দেখে — না থাকলে key-টাই ফেরায়, টেবিল যেমন ছিল তেমন থাকে
                Schema::table($table, fn (Blueprint $t) => $t->foreign($column)->references('id')->on($parent)->restrictOnDelete());
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== self::ROW_WITHOUT_A_PARENT) {
                    throw $e;
                }

                logger()->warning('Foreign key skipped: rows point at nothing.', ['table' => $table, 'column' => $column, 'parent' => $parent]);
            }
        }
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $links */
    public static function drop(array $links): void
    {
        foreach ($links as [$table, $column]) {
            if (Schema::hasColumn($table, $column) && self::has($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropForeign([$column]));
            }
        }
    }

    private static function has(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column]) {
                return true;
            }
        }

        return false;
    }
}
