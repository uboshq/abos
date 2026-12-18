<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পণ্যের বৈশিষ্ট্যের মান — RAM / স্টোরেজ, নেটওয়ার্ক … (নমুনা-v2 s7-এর ছাঁকনি; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বৈশিষ্ট্যটা মাস্টার তালিকার ([[ProductAttribute]], `mdm_product_attributes`); এখানে এক পণ্যের এক বৈশিষ্ট্যের একটা মান।
 * ⛔ FK-র নাম `ipav_` দিয়ে — MySQL-এ নাম গোটা ডেটাবেসে এক।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inv_product_attribute_values')) {
            return;
        }

        Schema::create('inv_product_attribute_values', function (Blueprint $t): void {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained('companies', 'id', 'ipav_company_fk')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('inv_products', 'id', 'ipav_product_fk')->cascadeOnDelete();
            $t->foreignId('attribute_id')->constrained('mdm_product_attributes', 'id', 'ipav_attribute_fk')->cascadeOnDelete();
            $t->string('value', 60);
            $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'ipav_created_by_fk')->nullOnDelete();
            $t->timestamps();

            $t->unique(['product_id', 'attribute_id'], 'ipav_product_attribute_unique');
            $t->index(['company_id', 'attribute_id', 'value'], 'ipav_attribute_value_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_product_attribute_values');
    }
};
