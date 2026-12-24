<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports\Filters;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * বিক্রয়ের রিপোর্টের সাধারণ ছাঁকনি — কে (গ্রাহক, এলাকা, বিক্রয়কর্মী) আর কী (পণ্য, ব্র্যান্ড, শ্রেণি)।
 *
 * ⭐ মালিক, ২৪ ডিসেম্বর ২০২৬: *"উপরের যে সার্চ বার বা ফিল্টার বার আছে … ফিল্টারগুলো কি ফিল্টার করতে হয় এগুলো প্রত্যেকটা দেখে
 *   ফিল্টারগুলো ঠিক করতে হবে"*। ⓘ মেপে দেখা গেল বিক্রয়ের বেশিরভাগ রিপোর্টে কেবল তারিখ আর শাখা — অথচ আন্তর্জাতিক বিক্রয়
 *   বিশ্লেষণে (SAP SD, Dynamics 365, Odoo) গ্রাহক, বিক্রয়কর্মী, এলাকা, পণ্য, ব্র্যান্ড, শ্রেণি সাধারণ ছাঁকনি।
 *
 * ⓘ নিয়ম [[MonthlySalesReport]]-এর থেকে এক জায়গায় আনা, যাতে প্রতিটা রিপোর্ট একই অর্থে ছাঁকে:
 *   - বিক্রয়কর্মী = গ্রাহকের এলাকার দায়িত্বে যিনি (`mdm_locations.assigned_to`) — "বিক্রয়কর্মী কেবল নিজের ডিলার" নিয়মের একই উৎস
 *   - এলাকা তিন ধাপ পর্যন্ত ওপরে মেলে (পয়েন্ট → এরিয়া → জেলা)
 *   - পণ্যের ছাঁকনি `whereExists` — রিপোর্টের নিজের `p` জোড়ের সাথে নাম মেলে না, সারিও দুইবার গোনা হয় না
 * ⛔ মানটা কেবল তখনই আসে যখন রিপোর্ট ছাঁকনিটা ঘোষণা করে ([[ReportFilters::resolve()]]) — ঘোষণা না করা রিপোর্টে কিছুই বদলায় না।
 */
final class SalesFilters
{
    /** রিপোর্টে বসানোর তালিকা — কে */
    public const WHO = ['customer_id', 'location_id', 'salesman_id'];

    /** রিপোর্টে বসানোর তালিকা — কী */
    public const WHAT = ['product_id', 'brand_id', 'category_id'];

    /**
     * গ্রাহক, এলাকা, বিক্রয়কর্মী — গ্রাহকের কলাম ধরে।
     *
     * @param  array<string, mixed>  $f
     */
    public static function who(Builder|EloquentBuilder $q, array $f, string $customerColumn): Builder|EloquentBuilder
    {
        $q->when(! empty($f['customer_id']), fn ($w) => $w->where($customerColumn, (int) $f['customer_id']));

        foreach (['location_id' => 'id', 'salesman_id' => 'assigned_to'] as $filter => $column) {
            if (empty($f[$filter])) {
                continue;
            }

            $want = (int) $f[$filter];

            $q->whereExists(fn ($e) => $e->from('customers as fc')
                ->leftJoin('mdm_locations as l1', 'l1.id', '=', 'fc.location_id')
                ->leftJoin('mdm_locations as l2', 'l2.id', '=', 'l1.parent_id')
                ->leftJoin('mdm_locations as l3', 'l3.id', '=', 'l2.parent_id')
                ->whereColumn('fc.id', $customerColumn)
                ->where(fn ($m) => $m->where("l1.{$column}", $want)
                    ->orWhere("l2.{$column}", $want)
                    ->orWhere("l3.{$column}", $want)));
        }

        return $q;
    }

    /**
     * পণ্য, ব্র্যান্ড, শ্রেণি — সারির পণ্যের কলাম ধরে।
     *
     * @param  array<string, mixed>  $f
     */
    public static function what(Builder|EloquentBuilder $q, array $f, string $productColumn): Builder|EloquentBuilder
    {
        $q->when(! empty($f['product_id']), fn ($w) => $w->where($productColumn, (int) $f['product_id']));

        foreach (['brand_id', 'category_id'] as $filter) {
            if (empty($f[$filter])) {
                continue;
            }

            $want = (int) $f[$filter];

            $q->whereExists(fn ($e) => $e->from('inv_products as fp')
                ->whereColumn('fp.id', $productColumn)
                ->where("fp.{$filter}", $want));
        }

        return $q;
    }
}
