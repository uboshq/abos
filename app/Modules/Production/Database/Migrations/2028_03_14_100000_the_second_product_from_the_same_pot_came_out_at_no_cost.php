<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ সহ-পণ্যের খরচের ভাগ (প্রোডাকশন স্যুট দ্বিতীয় ভাগ — ২৩ ডিসেম্বর ২০২৬)।
 *
 * এক হাঁড়ি থেকে দুই পণ্য (দুধ → মাখন + ঘোল, ধান → চাল + কুঁড়া): BOM-এর উপজাত সারিতে আদেশের খরচের কত % — SAP PP-র
 *   co-product apportionment, D365-এর cost allocation %, Odoo-র by-product cost share। বাকিটা মূল পণ্যের। ০% = উপজাত (শূন্য
 *   দরে ঢোকে, মূল পণ্য পুরো খরচ বহন করে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('prd_bom_lines', 'cost_share')) {
            Schema::table('prd_bom_lines', fn (Blueprint $t) => $t->decimal('cost_share', 5, 2)->default(0));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('prd_bom_lines', 'cost_share')) {
            Schema::table('prd_bom_lines', fn (Blueprint $t) => $t->dropColumn('cost_share'));
        }
    }
};
