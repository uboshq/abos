<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বাইরের দরজা — API চাবি আর ডিস্ট্রিবিউটরের ABOS সংযোগ (নমুনা v4-এর পর্দা ১৯–২০; মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * - `si_api_keys`  — একটা চাবি = একটা বাইরের সফটওয়্যার। `kind` api (অন্য ERP/সফটওয়্যার) বা abos (ডিস্ট্রিবিউটরের নিজের ABOS)।
 *                    ⛔ চাবির লেখা কখনো রাখা হয় না — কেবল SHA-256 ছাপ (`token_hash`) আর দেখানোর জন্য শেষ ৪ অক্ষর। চাবি একবারই দেখায়।
 *                    `distributor_id` থাকলে চাবিটা কেবল সেই ডিস্ট্রিবিউটরের তথ্য পাঠায়/পড়ে। `scopes` — কী করতে পারে।
 * - `si_api_calls` — প্রতিটা ডাকের এক সারি: কবে, কী, ফল, ফেরালে কারণ (পর্দা ১৯-এর "আজ পাঠানো · আজ ফেরানো")।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('name', 120);
            // api · abos
            $table->string('kind', 8)->default('api');
            $table->foreignId('distributor_id')->nullable()->constrained('si_distributors')->restrictOnDelete();
            $table->json('scopes');
            $table->string('token_hash', 64)->unique();
            $table->string('last_four', 4);
            // ABOS সংযোগে ডিস্ট্রিবিউটরের ABOS-এর ঠিকানা (কেবল দেখানো)
            $table->string('remote_url', 190)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'kind', 'revoked_at']);
        });

        Schema::create('si_api_calls', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->constrained('si_api_keys')->cascadeOnDelete();
            $table->string('method', 8);
            $table->string('path', 190);
            $table->unsignedSmallInteger('status');
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('entry_id')->nullable()->constrained('si_entries')->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'api_key_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_api_calls');
        Schema::dropIfExists('si_api_keys');
    }
};
