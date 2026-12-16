<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সাব-ক্যাটাগরি আর প্রস্তুতকারক কোম্পানি — মালিক, ১৬ ডিসেম্বর ২০২৬: "ক্যাটাগরি আছে, সাব ক্যাটাগরি নাই, ব্র্যান্ড আছে, কোম্পানি নাই"।
 *   ব্র্যান্ড/ক্যাটাগরির একই গড়ন; পণ্যে দুটো ঐচ্ছিক ঘর — পুরনো সারি যেমন ছিল (খালি)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mdm_product_sub_categories', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->nullable()->constrained('mdm_product_categories')->nullOnDelete();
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

        Schema::create('mdm_manufacturers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name_en', 120);
            $t->string('name_bn', 120);
            $t->string('country', 80)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::table('inv_products', function (Blueprint $t): void {
            $t->foreignId('sub_category_id')->nullable()->after('category_id')->constrained('mdm_product_sub_categories')->nullOnDelete();
            $t->foreignId('manufacturer_id')->nullable()->after('brand_id')->constrained('mdm_manufacturers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inv_products', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('sub_category_id');
            $t->dropConstrainedForeignId('manufacturer_id');
        });
        Schema::dropIfExists('mdm_product_sub_categories');
        Schema::dropIfExists('mdm_manufacturers');
    }
};
