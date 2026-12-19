<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ২০২৭_১২_১৯-এর ফেরতে-সই মাইগ্রেশন `ref` কলাম না থাকলে তবেই চলত — কিন্তু `ref` সবসময় ছিল, তাই
 *    `status`/`approval_id`/`decided_at` কোনোদিন যোগ হয়নি; ফেরত চাইলেই "Unknown column 'status'" (500)।
 *    এখানে প্রতিটা ধাপ নিজের পাহারায়। আর মার্কেটপ্লেসের অর্ডার ('marketplace', ১১ অক্ষর) ৮ অক্ষরের
 *    `channel`-এ ধরত না — কলাম ১৬ অক্ষর।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commerce_refunds')) {
            if (! Schema::hasColumn('commerce_refunds', 'status')) {
                Schema::table('commerce_refunds', function (Blueprint $table): void {
                    $table->string('status', 16)->default('done');
                });
            }
            if (! Schema::hasColumn('commerce_refunds', 'approval_id')) {
                Schema::table('commerce_refunds', function (Blueprint $table): void {
                    $table->foreignId('approval_id')->nullable();
                    $table->foreign('approval_id', 'cm_refund_approval_fk')->references('id')->on('approvals')->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('commerce_refunds', 'decided_at')) {
                Schema::table('commerce_refunds', function (Blueprint $table): void {
                    $table->timestamp('decided_at')->nullable();
                });
            }
            if (Schema::hasColumn('commerce_refunds', 'ref')) {
                Schema::table('commerce_refunds', function (Blueprint $table): void {
                    $table->string('ref', 120)->nullable()->change();
                });
            }
        }

        if (Schema::hasTable('commerce_orders') && Schema::hasColumn('commerce_orders', 'channel')) {
            Schema::table('commerce_orders', function (Blueprint $table): void {
                $table->string('channel', 16)->default('manual')->change();
            });
        }
    }

    public function down(): void
    {
        // ⓘ ইচ্ছে করে খালি — ফেরতের অবস্থা আর চওড়া channel ফেলে দিলে বই ভাঙে।
    }
};
