<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটির গ্রাহক-পাতা (মালিকের নমুনা B0, ট্যাব ৬ আর ৮): পছন্দ আর গোপন তথ্য (অ্যালার্জি, প্যাচ-টেস্ট) এক সারিতে,
 * আর রঙের ফর্মুলা কার্ড — প্রতি ভিজিটে কেবল নতুন লাইন।
 *
 * ⓘ গোপন ঘর দেখা কেবল `beauty.consent.view_sensitive` চাবিতে, আর প্রতিবার দেখা অডিটে লেখা ([[BeautyProfileCard]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_customer_profiles')) {
            Schema::create('bw_customer_profiles', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcp_company_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->unsignedBigInteger('favourite_professional_id')->nullable();
                $t->string('preferences', 500)->nullable();
                $t->string('allergies', 500)->nullable();
                $t->date('patch_test_on')->nullable();
                $t->string('patch_test_result', 12)->nullable();
                $t->string('sensitive_note', 1000)->nullable();
                $t->foreignId('updated_by')->nullable()->constrained('users', 'id', 'bwcp_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'customer_id'], 'bwcp_customer_uq');
            });
        }

        if (! Schema::hasTable('bw_colour_formulas')) {
            Schema::create('bw_colour_formulas', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcf_company_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwcf_branch_fk')->restrictOnDelete();
                $t->unsignedBigInteger('appointment_id')->nullable();
                $t->unsignedBigInteger('professional_id')->nullable();
                $t->date('done_on');
                $t->string('shades', 120);
                $t->decimal('shade_grams', 8, 2)->nullable();
                $t->decimal('developer_percent', 5, 2)->nullable();
                $t->decimal('developer_grams', 8, 2)->nullable();
                $t->unsignedSmallInteger('processing_minutes')->nullable();
                $t->string('note', 500)->nullable();
                $t->foreignId('recorded_by')->nullable()->constrained('users', 'id', 'bwcf_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['customer_id', 'done_on'], 'bwcf_customer_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_colour_formulas');
        Schema::dropIfExists('bw_customer_profiles');
    }
};
