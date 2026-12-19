<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — কোম্পানি-জোড়া এক প্রোফাইল (নকশা §0): গ্রাহকের "নিজের শাখা", দুটো প্রোফাইল মেলানোর খাতা, আর বার্তার সম্মতি।
 *
 * ⓘ customers.home_branch_id কেবল ট্যাগ — খাতা, বাকি আর বিক্রির "প্রতি শাখায় আলাদা গ্রাহক" নিয়ম এতে বদলায় না।
 * ⛔ ->after() নেই (লাইভের কলাম-ক্রম অজানা); FK-র নাম কোম্পানি-জোড়া অনন্য।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers')) {
            if (! Schema::hasColumn('customers', 'home_branch_id')) {
                Schema::table('customers', function (Blueprint $t): void {
                    $t->unsignedBigInteger('home_branch_id')->nullable();
                });
            }
            if (! Schema::hasIndex('customers', 'cust_home_branch_idx')) {
                Schema::table('customers', function (Blueprint $t): void {
                    $t->index('home_branch_id', 'cust_home_branch_idx');
                });
            }
            if (! Schema::hasForeignKey('customers', 'cust_home_branch_fk')) {
                Schema::table('customers', function (Blueprint $t): void {
                    $t->foreign('home_branch_id', 'cust_home_branch_fk')->references('id')->on('branches')->nullOnDelete();
                });
            }
}

        if (! Schema::hasTable('bw_profile_merges')) {
            Schema::create('bw_profile_merges', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->unsignedBigInteger('kept_customer_id');
                $t->unsignedBigInteger('merged_customer_id');
                $t->json('moved');
                $t->string('reason', 255);
                $t->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'merged_customer_id'], 'bwpm_merged_uq');
                $t->index('kept_customer_id');
            });
        }

        if (! Schema::hasTable('bw_profile_consents')) {
            Schema::create('bw_profile_consents', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->string('channel', 12);
                $t->boolean('granted');
                $t->string('source', 20);
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['customer_id', 'channel', 'id'], 'bwpc_latest_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_profile_consents');
        Schema::dropIfExists('bw_profile_merges');

        if (Schema::hasColumn('customers', 'home_branch_id')) {
            Schema::table('customers', function (Blueprint $t): void {
                $t->dropForeign('cust_home_branch_fk');
                $t->dropIndex('cust_home_branch_idx');
                $t->dropColumn('home_branch_id');
            });
        }
    }
};
