<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফেরতের সারিতে কোন পিস ফিরল — IMEI/সিরিয়াল (কোঅর্ডিনেটর, POS তালিকার ৭, ১১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ ধরা পড়েছে: বিক্রি-ফেরত পিসের খাতা ছুঁতই না — ফোন তাকে ফিরত, মজুদ বাড়ত, কিন্তু পিস খাতায় "বিক্রীত" থেকে যেত।
 *   আবার বেচা যেত না (কাউন্টার বলত "আগেই বেরিয়েছে"), আর ওয়ারেন্টির দাবিতে ফেরত দেওয়া ফোনও "ক্রেতার কাছে" দেখাত।
 * ⓘ খসড়া থেকে পাকা হওয়া পর্যন্ত নম্বরগুলো সারিতেই থাকে; পাকা হলে পিস `returned` ([[ReturnedPieces]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sal_return_lines', function (Blueprint $t): void {
            $t->json('serials')->nullable()->after('batch_id');
        });
    }

    public function down(): void
    {
        Schema::table('sal_return_lines', function (Blueprint $t): void {
            $t->dropColumn('serials');
        });
    }
};
