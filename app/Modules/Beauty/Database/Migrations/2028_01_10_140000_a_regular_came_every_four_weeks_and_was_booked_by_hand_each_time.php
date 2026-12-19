<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — নিয়মিত বুকিং (পরিকল্পনার §13 সারি ৭: "প্রতি ৪ সপ্তাহে")। এক সারির সব বুকিং একই series_key-এ বাঁধা,
 * যাতে ক্যালেন্ডার আর রিপোর্ট সারিটা চেনে; প্রতিটা বুকিং তবু আলাদা, নিজের অবস্থা নিয়ে চলে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_appointments', 'series_key')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->string('series_key', 40)->nullable();
            });
        }
        if (! Schema::hasIndex('bw_appointments', 'bwap_series_ix')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->index(['company_id', 'series_key'], 'bwap_series_ix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'series_key')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropIndex('bwap_series_ix');
                $t->dropColumn('series_key');
            });
        }
    }
};
