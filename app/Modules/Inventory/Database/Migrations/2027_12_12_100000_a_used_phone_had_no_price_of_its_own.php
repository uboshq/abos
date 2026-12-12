<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ পুরনো যন্ত্রের নিজের দাম আর দোকানের ওয়ারেন্টি — QC পাসের সময় বসে (কোঅর্ডিনেটর, POS তালিকার ৬, ১১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ একই মডেলের দুইটা পুরনো ফোন দুই দামে বিকোয় — গ্রেড, ব্যাটারি, দাগ। তাই দাম পণ্যের নয়, পিসের। আর পুরনো যন্ত্রে
 *   কোম্পানির ওয়ারেন্টি থাকে না; দোকান নিজে দেয়, দিনে (৭/১৫/৩০) — মাসে নয়।
 * ⛔ দাম না বসিয়ে QC পাস মানা ([[SerialNumberService::passQc()]]), আর কাউন্টারে অন্য দামে বেচা মানা ([[PosService]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_serial_numbers', function (Blueprint $t): void {
            $t->decimal('sale_price', 18, 4)->nullable()->after('qc_passed_by');
            $t->unsignedSmallInteger('shop_warranty_days')->nullable()->after('sale_price');
        });
    }

    public function down(): void
    {
        Schema::table('inv_serial_numbers', function (Blueprint $t): void {
            $t->dropColumn(['sale_price', 'shop_warranty_days']);
        });
    }
};
