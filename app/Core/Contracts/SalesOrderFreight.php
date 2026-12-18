<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * একটা বিক্রয় আদেশের বিলে কত ডেলিভারি চার্জ যোগ হবে — ডিজিটাল কমার্স D4 (20 Dec 2026)।
 *
 * ⓘ Sales কমার্স চেনে না, এই চুক্তি চেনে। কমার্সের অনলাইন অর্ডারে জোনের চার্জ থাকলে কমার্স বলে; না থাকলে কোরের খালি
 *    বাস্তবায়ন ([[\App\Core\Services\NoSalesOrderFreight]]) — শূন্য, বিল আগের মতোই।
 * ⛔ এটা কেবল অঙ্ক বলে। বিলে বসানো (একবারই, বিলের `freight_charge`-এ, খাতায় ভাড়ার আয়ে) Sales-এর নিজের পথে।
 */
interface SalesOrderFreight
{
    /** ⓘ ডেলিভারি চার্জ, চার দশমিকের লেখা; নেই হলে "0" */
    public function chargeFor(int $salesOrderId): string;
}
