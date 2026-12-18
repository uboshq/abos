<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সদস্যপদ ও স্তর (মালিক, ১৫ ডিসেম্বরের পয়েন্ট-মেম্বারশিপ নমুনা; ১৭ ডিসেম্বর: "শীঘ্রই" মেনু আসল পর্দা)।
 *
 * ⓘ তিনটা টেবিল:
 *   promotion_member_tiers   — স্তর: ১২ মাসের কেনাকাটার সীমা, পয়েন্টের গুণ, ছাড় %
 *   promotion_customer_tiers — কোন গ্রাহক কোন স্তরে; `source` auto (নিজে ওঠানামা) বা manual (সইয়ে বসানো, নিজে নড়ে না)
 *   promotion_tier_changes   — হাতে বদলের অনুরোধ, সইয়ের কাগজ ([[TierChange]])
 * ⛔ পয়েন্টের খাতা আলাদা নয় — একই [[LoyaltyLedger]]; স্তর কেবল বিলের পয়েন্টে গুণ দেয় ([[BillPointRule]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('promotion_member_tiers')) {
            Schema::create('promotion_member_tiers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('name_bn', 60)->nullable();
                $table->string('name_en', 60);
                $table->decimal('min_spend', 18, 4)->default(0);
                $table->decimal('points_multiplier', 6, 2)->default(1);
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->string('colour', 9)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'code'], 'promotion_member_tiers_code_unique');
            });
        }

        if (! Schema::hasTable('promotion_customer_tiers')) {
            Schema::create('promotion_customer_tiers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('tier_id')->constrained('promotion_member_tiers')->restrictOnDelete();
                $table->string('source', 10)->default('auto');
                $table->decimal('spend_12m', 18, 4)->default(0);
                $table->timestamp('since')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'customer_id'], 'promotion_customer_tiers_customer_unique');
                $table->index(['company_id', 'tier_id'], 'promotion_customer_tiers_tier_idx');
            });
        }

        if (! Schema::hasTable('promotion_tier_changes')) {
            Schema::create('promotion_tier_changes', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('from_tier_id')->nullable()->constrained('promotion_member_tiers')->nullOnDelete();
                $table->foreignId('to_tier_id')->nullable()->constrained('promotion_member_tiers')->nullOnDelete();
                $table->string('reason', 500);
                $table->string('status', 12)->default('pending');
                $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'customer_id', 'status'], 'promotion_tier_changes_customer_idx');
            });
        }

        /* ⓘ শুরুর চারটা স্তর — নমুনার মতো; পরে দোকান নিজে বদলায় (নতুন কোম্পানিতে [[MemberTier::ensureFor()]]) */
        $now = now();
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            // ⓘ আবার চালালে আগের স্তর থাকলে বাদ যায় (company_id, code অনন্য)
            DB::table('promotion_member_tiers')->insertOrIgnore(array_map(fn (array $t) => $t + [
                'company_id' => $companyId, 'discount_percent' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ], self::defaults()));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_tier_changes');
        Schema::dropIfExists('promotion_customer_tiers');
        Schema::dropIfExists('promotion_member_tiers');
    }

    /**
     * ⓘ হাতে লেখা — মাইগ্রেশন তার দিনের ছবি ([[MemberTier::DEFAULTS]]-এর একই চারটা)।
     *
     * @return list<array<string, mixed>>
     */
    private static function defaults(): array
    {
        return [
            ['code' => 'REGULAR', 'name_bn' => 'সাধারণ', 'name_en' => 'Regular', 'min_spend' => 0, 'points_multiplier' => 1, 'colour' => '#cbd5e1', 'sort' => 1],
            ['code' => 'SILVER', 'name_bn' => 'সিলভার', 'name_en' => 'Silver', 'min_spend' => 50000, 'points_multiplier' => 1.5, 'colour' => '#94a3b8', 'sort' => 2],
            ['code' => 'GOLD', 'name_bn' => 'গোল্ড', 'name_en' => 'Gold', 'min_spend' => 150000, 'points_multiplier' => 2, 'colour' => '#d4a017', 'sort' => 3],
            ['code' => 'PLATINUM', 'name_bn' => 'প্লাটিনাম', 'name_en' => 'Platinum', 'min_spend' => 300000, 'points_multiplier' => 3, 'colour' => '#6366f1', 'sort' => 4],
        ];
    }
};
