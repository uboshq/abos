<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ আন্তর্জাতিক মাস্টার ডাটা — মালিক, ১৬ ডিসেম্বর ২০২৬: "মাস্টার ডাটা যাতে আন্তর্জাতিক নিয়মই হয় … কোনো কিছু যাতে ভুল না হয়"।
 *   দেশ (ISO 3166-1), HS কোড (WCO), পণ্যের বৈশিষ্ট্য, ব্যাংক (SWIFT/BIC, রাউটিং), ইনকোটার্মস ২০২০, এককের UN/ECE Rec 20 কোড।
 *   পণ্যে HS কোড আর উৎপত্তির দেশ; প্রস্তুতকারকের দেশ লেখা থেকে দেশের তালিকায়। ⓘ সব ঐচ্ছিক — পুরনো সারি যেমন ছিল।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mdm_countries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name_en', 120);
            $t->string('name_bn', 120);
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('mdm_hs_codes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name_en', 120);
            $t->string('name_bn', 120);
            $t->decimal('customs_duty', 7, 2)->nullable();
            $t->decimal('vat_rate', 7, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('mdm_product_attributes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name_en', 120);
            $t->string('name_bn', 120);
            $t->string('values', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('mdm_banks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name_en', 120);
            $t->string('name_bn', 120);
            $t->string('swift_code', 11)->nullable();
            $t->string('routing_no', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('mdm_incoterms', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name_en', 120);
            $t->string('name_bn', 120);
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::table('mdm_manufacturers', function (Blueprint $t): void {
            $t->dropColumn('country');
            $t->foreignId('country_id')->nullable()->after('name_bn')->constrained('mdm_countries')->nullOnDelete();
        });

        Schema::table('inv_products', function (Blueprint $t): void {
            $t->foreignId('hs_code_id')->nullable()->after('manufacturer_id')->constrained('mdm_hs_codes')->nullOnDelete();
            $t->foreignId('origin_country_id')->nullable()->after('hs_code_id')->constrained('mdm_countries')->nullOnDelete();
        });

        Schema::table('mdm_units', function (Blueprint $t): void {
            $t->string('intl_code', 3)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('mdm_units', function (Blueprint $t): void {
            $t->dropColumn('intl_code');
        });
        Schema::table('inv_products', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('hs_code_id');
            $t->dropConstrainedForeignId('origin_country_id');
        });
        Schema::table('mdm_manufacturers', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('country_id');
            $t->string('country', 80)->nullable();
        });
        foreach (['mdm_incoterms', 'mdm_banks', 'mdm_product_attributes', 'mdm_hs_codes', 'mdm_countries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
