<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ ডিপোর মজুদ — পরিকল্পনার গ-৫, নমুনা v6 ("ডিপোর মজুদ · দেখবেন: NSM · দিনশেষে পণ্য ধরে কত আছে"; API "POST মজুদ";
 *   মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ মজুদ একটা দিনের ছবি, লেনদেন নয় — ডিপো × দিন × পণ্য একটাই সারি; একই দিনে আবার পাঠালে নতুনটা বসে।
 * ⓘ `api_key_id` = কোন সংযোগ শেষ পাঠাল (ইতিহাসের জন্য); সংযোগ মুছলেও মজুদের ছবি থাকে।
 * ⛔ এটা সেলস ইন্টেলিজেন্সের রিপোর্টের মজুদ — ABOS-এর Inventory-র খাতা নয়, ওখানে কিছু লেখে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_stock_counts', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('distributor_id')->constrained('si_distributors')->cascadeOnDelete();
            $table->date('as_of');
            $table->foreignId('product_id')->constrained('inv_products')->cascadeOnDelete();
            $table->decimal('qty', 14, 3);
            $table->foreignId('api_key_id')->nullable()->constrained('si_api_keys')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'distributor_id', 'as_of', 'product_id'], 'si_stock_one_per_day');
            $table->index(['company_id', 'as_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_stock_counts');
    }
};
