<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফার্মেসির মাস্টার ডাটা — মালিক, ১৮ ডিসেম্বর ২০২৬: "ম্যানুফ্যাকচারার, কোম্পানি, ব্র্যান্ড, তারপর জেনারিক নাম, স্ট্রেংথ, ফর্ম …
 *   সবগুলো মাস্টার ডাটাতে যাতে ক্রিয়েট করা যায়" আর "ইম্পোর্টার কোম্পানি তো লাগবে"।
 * - আমদানিকারক (দেশ, লাইসেন্স), থেরাপিউটিক শ্রেণি, জেনেরিক (শ্রেণি সহ), ফর্ম, শক্তি — প্রস্তুতকারকের একই গড়ন
 * - পণ্যে দুটো ঐচ্ছিক ঘর: আমদানিকারক, ফর্ম। জেনেরিক আর শক্তি পণ্যে লেখাই থাকে (কাউন্টারের জেনেরিক বোতাম সেটা পড়ে) —
 *   ফর্মে মাস্টারের তালিকা থেকে বাছা যায়।
 * ⓘ বাইরের চাবির নাম টেবিলের নাম থেকে — সব আলাদা।
 */
return new class extends Migration
{
    private const PLAIN = ['mdm_drug_classes', 'mdm_dosage_forms', 'mdm_strengths'];

    public function up(): void
    {
        foreach (self::PLAIN as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $this->shape($t);
            });
        }

        Schema::create('mdm_importers', function (Blueprint $t): void {
            $this->shape($t);
            $t->foreignId('country_id')->nullable()->constrained('mdm_countries')->nullOnDelete();
            $t->string('license_no', 60)->nullable();
        });

        Schema::create('mdm_generics', function (Blueprint $t): void {
            $this->shape($t);
            $t->foreignId('drug_class_id')->nullable()->constrained('mdm_drug_classes')->nullOnDelete();
        });

        Schema::table('inv_products', function (Blueprint $t): void {
            $t->foreignId('importer_id')->nullable()->after('manufacturer_id')->constrained('mdm_importers')->nullOnDelete();
            $t->foreignId('dosage_form_id')->nullable()->after('strength')->constrained('mdm_dosage_forms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inv_products', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('importer_id');
            $t->dropConstrainedForeignId('dosage_form_id');
        });
        Schema::dropIfExists('mdm_generics');
        Schema::dropIfExists('mdm_importers');
        foreach (self::PLAIN as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function shape(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('company_id')->constrained()->cascadeOnDelete();
        $t->string('code', 32);
        $t->string('name_en', 120);
        $t->string('name_bn', 120)->nullable();
        $t->boolean('is_active')->default(true);
        $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->uuid('public_id')->unique();
        $t->timestamps();
        $t->softDeletes();
        $t->unique(['company_id', 'code']);
    }
};
