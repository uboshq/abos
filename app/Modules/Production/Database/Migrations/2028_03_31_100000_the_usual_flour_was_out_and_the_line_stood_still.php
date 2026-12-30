<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিকল্প কাঁচামাল (প্রোডাকশন স্যুট মান মেলানো — ৩০ ডিসেম্বর ২০২৬; SAP PP-র alternative item, D365-এর item substitution)।
 *
 * এক ব্র্যান্ডের ময়দা শেষ, অন্যটা গুদামে আছে — আগে আদেশে কেবল BOM-এর নিজের পণ্যই দেওয়া যেত, তাই হয় লাইন দাঁড়িয়ে থাকত, নয়তো
 *   অন্য মাল খাতার বাইরে যেত। এখন BOM-এর কাঁচামালের সারিতে একটা বিকল্প আর তার অনুপাত (মূল ১ এককের বদলে কত একক)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('prd_bom_lines', 'substitute_product_id')) {
            Schema::table('prd_bom_lines', function (Blueprint $t): void {
                $t->foreignId('substitute_product_id')->nullable()->constrained('inv_products', 'id', 'prdbl_sub_fk')->restrictOnDelete();
                $t->decimal('substitute_ratio', 12, 4)->default(1);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('prd_bom_lines', 'substitute_product_id')) {
            Schema::table('prd_bom_lines', function (Blueprint $t): void {
                $t->dropForeign('prdbl_sub_fk');
                $t->dropColumn(['substitute_product_id', 'substitute_ratio']);
            });
        }
    }
};
