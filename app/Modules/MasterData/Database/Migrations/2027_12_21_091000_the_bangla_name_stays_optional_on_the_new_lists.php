<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ abos-64 (Mac run fc20, TheFormSaidOptionalTheColumnSaidRequiredTest) — মাস্টারের ফর্মে বাংলা নাম ঐচ্ছিক (সব তালিকায় একই
 *   [[MasterListController]] নিয়ম), অথচ ১৬ ডিসেম্বরের নতুন সাতটা তালিকায় ঘরটা বাধ্যতামূলক ছিল: ফাঁকা রেখে সংরক্ষণে ৫০০।
 *   অন্য সব মাস্টারের মতো এখানেও ঘরটা খালি থাকতে পারে।
 */
return new class extends Migration
{
    private const TABLES = [
        'mdm_banks', 'mdm_countries', 'mdm_hs_codes', 'mdm_incoterms', 'mdm_manufacturers', 'mdm_product_attributes', 'mdm_product_sub_categories',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->string('name_bn', 120)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // ⓘ ফেরানো হয় না — খালি বাংলা নামের সারি থাকলে NOT NULL বসানো ভাঙত
    }
};
