<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কোড মেলানো আর অপেক্ষার এন্ট্রি — নমুনা v6-এর পর্দা ২৫ (মালিক, ৭ ডিসেম্বর ২০২৬:
 *    "সেলস ইন্টেলিজেন্স আলাদা করে … অন্য কোম্পানির সফটওয়্যার থেকে কানেক্ট")।
 *
 * ⛔ আগে: বাইরের সফটওয়্যারের SR/দোকান/পণ্যের কোড আমাদের কোডের সাথে হুবহু না মিললে পুরো এন্ট্রি 422-এ ফিরত।
 *    অন্য সফটওয়্যারের কোড প্রায় সবসময় আলাদা — তাই কার্যত কোনো ডিপো সংযোগ দিতে পারত না।
 *
 * - `si_code_maps`       — একটা চাবি (= একটা বাইরের সফটওয়্যার) তার নিজের যে কোড পাঠায়, আমাদের কোন সারি সেটা।
 *                          `our_id` খালি = চেনা হয়নি এখনো (মেলানোর পাতায় "হাতে বাছুন")। `hint_*` — তাদের পাঠানো নাম/ফোন/বারকোড,
 *                          প্রস্তাব বানাতে। `suggested_id` — সফটওয়্যারের প্রস্তাব (ফোন বা বারকোড হুবহু); মানুষ পাকা না করলে কাজে লাগে না।
 * - `si_waiting_entries` — যে এন্ট্রির কোনো কোড চেনা হয়নি, পুরো এন্ট্রিটা এখানে অপেক্ষা করে (202)।
 *                          ⛔ অর্ধেক এন্ট্রি ঢোকানো হয় না — ডিপোর বিলের মোট আর আমাদের মোট সবসময় এক থাকে।
 *                          কোড মেলালে নিজে ঢোকে (`landed` + `entry_id`); বাদ দিলে কারণসহ `dropped`, ইতিহাসে থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_code_maps', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->constrained('si_api_keys')->cascadeOnDelete();
            // distributor · sr · outlet · product
            $table->string('kind', 12);
            $table->string('their_code', 64);
            $table->string('hint_name', 120)->nullable();
            $table->string('hint_phone', 32)->nullable();
            $table->string('hint_barcode', 64)->nullable();
            $table->unsignedBigInteger('suggested_id')->nullable();
            // phone · barcode · name
            $table->string('suggested_by', 12)->nullable();
            $table->unsignedBigInteger('our_id')->nullable();
            $table->timestamp('mapped_at')->nullable();
            $table->foreignId('mapped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'api_key_id', 'kind', 'their_code'], 'si_code_maps_one_code');
            $table->index(['company_id', 'api_key_id', 'kind', 'our_id']);
        });

        Schema::create('si_waiting_entries', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->constrained('si_api_keys')->cascadeOnDelete();
            $table->string('idempotency_key', 64)->nullable();
            $table->string('kind', 12);
            $table->date('entry_date');
            $table->json('payload');
            // [{kind, code}] — যে কোডগুলো চেনা হয়নি
            $table->json('missing');
            // waiting · landed · dropped
            $table->string('status', 10)->default('waiting');
            $table->foreignId('entry_id')->nullable()->constrained('si_entries')->nullOnDelete();
            $table->string('drop_reason', 255)->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'api_key_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_waiting_entries');
        Schema::dropIfExists('si_code_maps');
    }
};
