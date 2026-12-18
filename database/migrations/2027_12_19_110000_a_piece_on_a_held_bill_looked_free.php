<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রাখা বিলের পিস (নমুনা v2 s2, অমিল ৩৬, ১৯ ডিসেম্বর ২০২৬) — F5-এ রাখা বিল কোন IMEI/সিরিয়াল বেছেছিল, তা মনে থাকে।
 * ⓘ আগে রাখা বিল কেবল সারি আর মজুদ আটকাত; পিস বাছার তালিকায় সেই ফোন "বিক্রিযোগ্য" দেখাত, আরেক কাউন্টার বেচে দিতে পারত।
 * ⓘ বিলের মাথায় একটা তালিকা, সারিতে নয় — খসড়া বানানোর সময় একই পণ্যের সারি মিশতে পারে, নম্বরের তালিকা মেশে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_invoices', 'parked_serials')) {
            Schema::table('sal_invoices', function (Blueprint $table): void {
                $table->json('parked_serials')->nullable()->after('parked_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table): void {
            $table->dropColumn('parked_serials');
        });
    }
};
