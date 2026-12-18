<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৬১ — বড় COD অর্ডারে ফোনের কোড (ভুয়া অর্ডার আর ফেরত পার্সেলের ঝুঁকি; Shopify/BigCommerce-এর COD OTP অ্যাপ)।
 * ⓘ 0 = বন্ধ (ডিফল্ট)। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'cod_otp_over')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->decimal('cod_otp_over', 18, 4)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'cod_otp_over')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('cod_otp_over');
            });
        }
    }
};
