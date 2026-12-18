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
        Schema::table('commerce_refunds', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approval_id');
            $table->dropColumn(['status', 'decided_at']);
        });
    }
};
