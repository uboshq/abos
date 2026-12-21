<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * ⭐ "দুইজন একসাথে" পরীক্ষার জন্য আসল কমিট — Laravel-এর DatabaseMigrations-এর মতো, কিন্তু শেষে সব মাইগ্রেশন উল্টায় না
 * (Mac run rt21x/rt21mig, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ DatabaseMigrations শেষে `migrate:rollback` চালায় — প্রতিটা মাইগ্রেশনের down()। ৪৫টা down()-এ company_id-দিয়ে-শুরু
 *   সূচক ফেলা হয়, যেটা কখনো কখনো কোম্পানির বিদেশি চাবি ধরে রাখে (MySQL 1553)। একটাই ভাঙলে পরীক্ষা ভাঙে, আর টেস্টের ডেটাবেজ
 *   আধা-উল্টানো থাকে — পরের পরীক্ষাগুলো (ছাপা, গিফট কার্ড …) মিথ্যা লাল।
 * ⓘ উল্টানোর দরকারও নেই: শেষে কেবল "আবার বানাতে হবে" চিহ্ন — পরের পরীক্ষা `migrate:fresh` করে সব ফেলে নতুন বানায়।
 *   আসল দোকানে মাইগ্রেশন কখনো উল্টানো হয় না (ডিপ্লয় সামনের দিকেই)।
 */
trait MigratesFreshForRealCommits
{
    public function setUpMigratesFreshForRealCommits(): void
    {
        $this->artisan('migrate:fresh');
        $this->app[Kernel::class]->setArtisan(null);

        $this->beforeApplicationDestroyed(function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }
}
