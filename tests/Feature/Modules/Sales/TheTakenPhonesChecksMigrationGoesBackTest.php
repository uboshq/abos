<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ⭐ s3-এর মাইগ্রেশন (origin_bill_no; অবস্থার যাচাই এখন s4-এর `checks` কলামে) ফেরানো যায় আর আবার বসানো যায় — ডিপ্লয় ফেরাতে হলে আটকায় না।
 *
 * ⚠️ MySQL-এ DDL চলতি লেনদেন নিজে থেকে কমিট করে ([[NobodyEverHeardItBreakTest]]) — তাই এই ক্লাস কিছু বীজ বসায় না
 *   (স্থায়ী হওয়ার মতো সারি নেই), আর `finally`-তে কলামগুলো ফিরিয়ে দেয়, যাতে বাকি সুইট সেগুলো পায়।
 */
final class TheTakenPhonesChecksMigrationGoesBackTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'app/Modules/Sales/Database/Migrations/2027_12_18_150000_the_taken_phone_kept_what_the_counter_checked.php';

    public function test_the_migration_goes_down_and_up_again(): void
    {
        $migration = require base_path(self::FILE);
        $this->assertTrue(Schema::hasColumn('sal_trade_ins', 'origin_bill_no'), '⛔ মাইগ্রেশন চলেনি।');

        try {
            $migration->down();
            $this->assertFalse(Schema::hasColumn('sal_trade_ins', 'origin_bill_no'), '⛔ down() origin_bill_no সরায় না।');
            $this->assertTrue(Schema::hasColumn('sal_trade_ins', 'checks'), '⛔ down() s4-এর checks কলামও সরিয়ে দিল।');
        } finally {
            if (! Schema::hasColumn('sal_trade_ins', 'origin_bill_no')) {
                $migration->up();
            }
        }

        $this->assertTrue(Schema::hasColumn('sal_trade_ins', 'origin_bill_no'), '⛔ up() আবার চলে না।');
    }
}
