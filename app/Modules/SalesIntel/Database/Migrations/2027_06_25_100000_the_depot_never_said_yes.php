<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ ডিপোর সম্মতি আর অনুমতির সীমা — নমুনা v6-এর পর্দা ২৪ (মালিক, ৭ ডিসেম্বর ২০২৬; পরিকল্পনার গ-৩ আর গ-৪)।
 *
 * ── কেন লাগল ─────────────────────────────────────────────────────────
 * এতদিন চাবি কেবল কোম্পানির দিক থেকে বানানো যেত। কিন্তু ডিপোর নিজের সফটওয়্যারের তথ্য ডিপোর — ডিপোর মালিক
 * না জেনে তাঁর বিক্রির খাতা অন্য কোম্পানির ঘরে ঢুকত। এখন ডিস্ট্রিবিউটরের চাবি "অপেক্ষায়" জন্মায়; ডিপোর মালিক
 * একটা লিংকে দেখেন কী চাওয়া হচ্ছে, নাম-ফোন লিখে "হ্যাঁ" দেন, আর যেকোনো সময় একই লিংকে বন্ধ করতে পারেন।
 *
 * - `consent`        none (কোম্পানির নিজের সফটওয়্যার — কারো সম্মতি লাগে না) · pending · granted · withdrawn
 * - `consent_hash`   লিংকের টোকেনের SHA-256 — টোকেন নিজে রাখা হয় না (চাবির মতোই)
 * - `consent_name/phone/at` কে, কবে "হ্যাঁ" দিলেন — প্রমাণ; `withdrawn_at` কবে বন্ধ করলেন
 * - `data_from`      এর আগের তারিখের এন্ট্রি নেওয়া হয় না
 * - `brand_ids`      থাকলে কেবল এই ব্র্যান্ডগুলোর পণ্য (ফাঁকা = সব)
 * - `per_day`        দিনে সর্বোচ্চ কতবার পাঠাতে পারে (ফাঁকা = কেবল মিনিটের সাধারণ সীমা)
 * - `file_columns`   ডিপোর নিজের Excel-এর কোন কলাম আমাদের কোন ঘর — একবার মেলালে পরের ফাইলে নিজে (পরিকল্পনার গ-৬)
 *
 * ⓘ আগের চাবিগুলো `none`-এ থাকে — যেমন চলছিল তেমনই চলে; নতুন ডিস্ট্রিবিউটর-চাবি পর্দা থেকে বানালে তবে `pending`।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->string('consent', 10)->default('none')->after('remote_url');
            $table->string('consent_hash', 64)->nullable()->unique()->after('consent');
            $table->string('consent_name', 120)->nullable()->after('consent_hash');
            $table->string('consent_phone', 20)->nullable()->after('consent_name');
            $table->timestamp('consented_at')->nullable()->after('consent_phone');
            $table->timestamp('withdrawn_at')->nullable()->after('consented_at');
            $table->date('data_from')->nullable()->after('withdrawn_at');
            $table->json('brand_ids')->nullable()->after('data_from');
            $table->unsignedInteger('per_day')->nullable()->after('brand_ids');
            $table->json('file_columns')->nullable()->after('per_day');
        });
    }

    public function down(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->dropUnique(['consent_hash']);
            $table->dropColumn(['consent', 'consent_hash', 'consent_name', 'consent_phone', 'consented_at', 'withdrawn_at', 'data_from', 'brand_ids', 'per_day', 'file_columns']);
        });
    }
};
