<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ হাতে পয়েন্ট যোগ/বিয়োগের অনুরোধ — অনুমোদনের কাগজ (রিওয়ার্ড পয়েন্ট P2, CO/মালিক ২০ ডিসেম্বর ২০২৬; [[PointAdjustment]])।
 * ⓘ অনুমোদনের ছক না থাকলে আগের মতোই সরাসরি খাতায়; ছক থাকলে অনুমোদনের পরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('promotion_point_adjustments')) {
            return;
        }

        Schema::create('promotion_point_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies', 'id', 'ppa_company_fk')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'ppa_branch_fk')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers', 'id', 'ppa_customer_fk')->cascadeOnDelete();
            /* ⓘ ধনাত্মক = যোগ, ঋণাত্মক = বিয়োগ */
            $table->decimal('points', 18, 4);
            $table->string('note', 255);
            $table->boolean('never_expires')->default(false);
            $table->string('status', 12)->default('pending');
            $table->foreignId('approval_id')->nullable()->constrained('approvals', 'id', 'ppa_approval_fk')->nullOnDelete();
            $table->foreignId('loyalty_entry_id')->nullable()->constrained('promotion_loyalty_entries', 'id', 'ppa_entry_fk')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users', 'id', 'ppa_requested_fk')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'customer_id', 'status'], 'ppa_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_point_adjustments');
    }
};
