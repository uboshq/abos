<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Core\Support\ListSummary;

/**
 * ⭐ ফোনের পুরনো `total` — তালিকার মোটের ([[ListSummary]]) দলগুলো থেকে, নিজে যোগ করে নয় (excuse কাটা, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ আগের মতোই: ফেরত আর বাতিল বাদে সব ([[SalesOrderStatus::UNCOUNTED]], [[DeliveryOrderStatus::UNCOUNTED]]) — ওয়েবের
 * সর্বমোটের সাথে এক অঙ্ক ([[TheListTotalLeavesOutWhatNeverHappenedTest]])। দুই দশমিকে, আগের মতো।
 */
final class HappenedTotal
{
    /** @param  array<string, mixed>  $summary  [[ListSummary::of()]]-এর ফল */
    public static function of(array $summary): string
    {
        $total = '0';

        foreach ([ListSummary::COUNTED, ListSummary::PENDING, ListSummary::DRAFT] as $group) {
            $total = bcadd($total, (string) ($summary[$group]['total'] ?? '0'), 4);
        }

        return bcadd($total, '0', 2);
    }

    /**
     * ছাঁকনি যা রেখেছে তার সবটা — প্রতিটা দল (open দল নয়, counted-এর ভিতরের অংশ), চার দশমিকে; যে তালিকা নিজের ছাঁকনিতেই
     * বাতিল লুকায় ([[SalesPaperApiController]]), তার আগের `SUM(total)`-এর একই অঙ্ক।
     *
     * @param  array<string, mixed>  $summary  [[ListSummary::of()]]-এর ফল
     */
    public static function everyGroup(array $summary): string
    {
        $total = '0';

        foreach (ListSummary::GROUPS as $group) {
            $total = bcadd($total, (string) ($summary[$group]['total'] ?? '0'), 4);
        }

        return $total;
    }
}
