<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফেরতে সই — মালিকের নিয়ম "সব জায়গায় সই, কোম্পানির সুইচে চালু/বন্ধ" (CO, 17 Dec 2026)।
 *    অপেক্ষার ফেরতে এখনো নম্বর থাকে না, তাই `ref` ফাঁকা হতে পারে। ⓘ পুরনো সারি সবই হয়ে যাওয়া ফেরত (done)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_refunds', 'ref')) {
            Schema::table('commerce_refunds', function (Blueprint $table): void {
                $table->string('ref', 120)->nullable()->change();
                $table->string('status', 16)->default('done')->after('reason');
                $table->foreignId('approval_id')->nullable()->after('status')->constrained('approvals')->nullOnDelete();
                $table->timestamp('decided_at')->nullable()->after('approval_id');
            });
        }
    }

    public function down(): void
    {
        /*
         * ⛔ ২৪ ডিসেম্বর ২০২৬ (TheBellMigrationGoesBackCleanly, 1091, i24e2): উপরের up() অনেক গাছে কিছুই বসায়নি — ঘরগুলো এনেছে
         *   2028_02_10 (`cm_refund_approval_fk` নামে FK), আর তার down() ইচ্ছে করে খালি। তাই ডিফল্ট নামে FK মোছা ভেঙে পড়ত।
         *   এখন approval_id-এর ওপর যে FK আছে, তার আসল নামেই মোছা; তারপর যে ঘর আছে কেবল সেটা — প্রতিটা ধাপ নিজের পাহারায়।
         */
        if (! Schema::hasTable('commerce_refunds')) {
            return;
        }
        foreach (Schema::getForeignKeys('commerce_refunds') as $fk) {
            if (($fk['columns'] ?? []) === ['approval_id']) {
                Schema::table('commerce_refunds', function (Blueprint $table) use ($fk): void {
                    $table->dropForeign((string) $fk['name']);
                });
            }
        }
        foreach (['approval_id', 'status', 'decided_at'] as $col) {
            if (Schema::hasColumn('commerce_refunds', $col)) {
                Schema::table('commerce_refunds', function (Blueprint $table) use ($col): void {
                    $table->dropColumn($col);
                });
            }
        }
    }
};
