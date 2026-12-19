<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ স্টোরেজ — প্রতিটা কোম্পানির ফাইল কত জায়গা নিল, প্ল্যানের সীমা, আর বাড়তি GB-র দাম (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `company_storage` — একটা কোম্পানির একটা সারি: চলতি মোট বাইট (প্রতিটা সংযুক্তি জমায় বাড়ে), ৮০%-এর খবর কবে গেল, আর
 *   শেষ কবে ডিস্ক থেকে গোনা হলো (`storage:recount`)। ⓘ `platform_plans.extra_storage_gb_price` — প্ল্যানের বাইরে প্রতি GB-র
 *   মাসিক দাম, বাড়তি ব্যবহারকারী/শাখার মতো বিলে ওঠে ([[PlatformBilling::preview()]])।
 * ⓘ ৩,০০০ টাকা পর্যন্ত মাসিক দামের প্ল্যান ১ GB — কেবল যেখানে বীজের ২ GB অবিকৃত আছে (প্ল্যাটফর্ম নিজে বদলে থাকলে সেটাই থাকে)।
 * ⛔ প্রতিটা ধাপ নিজের পাহারায় — মাঝপথে থামলে আবার চালালে শেষ হয়; `->after()` নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_storage')) {
            Schema::create('company_storage', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('used_bytes')->default(0);
                $table->timestamp('warned_at')->nullable();       // ৮০%-এর খবর — একবারই; ৮০%-এর নিচে নামলে খালি হয়
                $table->timestamp('counted_at')->nullable();      // শেষ ডিস্ক-গোনা
                $table->timestamps();
                $table->unique('company_id', 'cstore_company_unique');
                $table->foreign('company_id', 'cstore_company_fk')->references('id')->on('companies')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('platform_plans') && ! Schema::hasColumn('platform_plans', 'extra_storage_gb_price')) {
            Schema::table('platform_plans', function (Blueprint $table) {
                $table->decimal('extra_storage_gb_price', 14, 2)->default(0);
            });
        }

        if (Schema::hasTable('platform_plans') && Schema::hasColumn('platform_plans', 'storage_mb')) {
            DB::table('platform_plans')->where('monthly_price', '<=', 3000)->where('storage_mb', 2048)->update(['storage_mb' => 1024]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('platform_plans', 'extra_storage_gb_price')) {
            Schema::table('platform_plans', function (Blueprint $table) {
                $table->dropColumn('extra_storage_gb_price');
            });
        }

        Schema::dropIfExists('company_storage');
    }
};
