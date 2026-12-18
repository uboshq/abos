<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স D5খ (22 Dec 2026): ক্রেতার অ্যাকাউন্ট — ফোনে এককালীন কোড (OTP), নিজের অর্ডার, ঠিকানার খাতা।
 *
 * `commerce_buyer_codes` — ⛔ কোড কখনো সরাসরি নয়, কেবল HMAC (`code_hash`); ১০ মিনিট, ৫ চেষ্টা, একবারই।
 * `commerce_buyer_addresses` — গ্রাহকের সংরক্ষিত ঠিকানা; ⓘ গ্রাহক নিজেই ABOS-এর গ্রাহক ([[Customer]]) — নতুন "ক্রেতা" টেবিল নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_buyer_codes')) {
            Schema::create('commerce_buyer_codes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmbc_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmbc_sf_fk')->cascadeOnDelete();
                $table->string('phone', 20);
                $table->char('code_hash', 64);
                $table->unsignedTinyInteger('tries')->default(0);
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();

                $table->index(['storefront_id', 'phone', 'created_at'], 'cmbc_phone_ix');
            });
        }

        if (! Schema::hasTable('commerce_buyer_addresses')) {
            Schema::create('commerce_buyer_addresses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmba_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmba_cu_fk')->cascadeOnDelete();
                $table->string('label', 40);
                $table->string('name', 120);
                $table->string('phone', 20);
                $table->string('address', 500);
                $table->string('area', 120)->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index('customer_id', 'cmba_cu_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_buyer_addresses');
        Schema::dropIfExists('commerce_buyer_codes');
    }
};
