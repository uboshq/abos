<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ পুনর্কাজ আর ভেঙে আলাদা করা (প্রোডাকশন স্যুট দ্বিতীয় ভাগ — ২৩ ডিসেম্বর ২০২৬).
 *
 * ⓘ BOM-এর `purpose`: make (সাধারণ) · rework (পুনর্কাজ — পণ্যটা নিজেই কাঁচামাল, সঙ্গে বাড়তি উপকরণ আর শ্রম; SAP-এর rework BOM)।
 * ⓘ আদেশের `kind`: make · rework · unbuild (ভেঙে আলাদা — তৈরি মাল মজুদ থেকে বেরিয়ে BOM-এর উপকরণ ফেরত; Odoo-র unbuild order)।
 * ⛔ আগে খারাপ ব্যাচ সারানো বা খুলে উপকরণ ফেরত নেওয়া খাতার বাইরে হত — মজুদে ভুল মাল আর ভুল দাম থেকে যেত।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prd_boms') && ! Schema::hasColumn('prd_boms', 'purpose')) {
            Schema::table('prd_boms', function (Blueprint $table): void {
                $table->string('purpose', 10)->default('make');
            });
        }

        if (Schema::hasTable('prd_orders') && ! Schema::hasColumn('prd_orders', 'kind')) {
            Schema::table('prd_orders', function (Blueprint $table): void {
                $table->string('kind', 10)->default('make');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prd_orders') && Schema::hasColumn('prd_orders', 'kind')) {
            Schema::table('prd_orders', function (Blueprint $table): void {
                $table->dropColumn('kind');
            });
        }

        if (Schema::hasTable('prd_boms') && Schema::hasColumn('prd_boms', 'purpose')) {
            Schema::table('prd_boms', function (Blueprint $table): void {
                $table->dropColumn('purpose');
            });
        }
    }
};
