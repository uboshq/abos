<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ ইমেইলে ফাইল — পরিকল্পনার গ-৭, নমুনা v6 ("প্রতিটা ডিপোর নিজের ঠিকানা, যেমন madina@in.si-abos.com। অচেনা ঠিকানার মেইল ফেরে।";
 *   মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * - `si_api_keys.mail_name`     সংযোগের নিজের ঠিকানার নাম (madina-7k2q) — পুরো সার্ভারে একটাই; ঠিকানা = নাম + সার্ভারের ঠিকানার ছাঁচ
 * - `si_api_keys.mail_senders`  কোন কোন ঠিকানা থেকে পাঠাতে পারে — এর বাইরের মেইল কারণসহ ফেরে, কিছু ঢোকে না
 * - `si_mail_receipts`          প্রতিটা আসা মেইল — কে, কবে, কোন ফাইল, কী হল (ঢুকল / অপেক্ষায় / থামল / ফেরানো)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->string('mail_name', 40)->nullable()->unique()->after('sheet_status');
            $table->json('mail_senders')->nullable()->after('mail_name');
        });

        Schema::create('si_mail_receipts', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->constrained('si_api_keys')->cascadeOnDelete();
            // ⓘ একই মেইল দুবার পড়া হলেও একবারই — Message-ID দিয়ে চেনা
            $table->string('message_id', 190);
            $table->string('sender', 190);
            $table->string('subject', 190)->nullable();
            // landed · waiting · stopped · refused · already
            $table->string('result', 8);
            $table->unsignedInteger('landed')->default(0);
            $table->unsignedInteger('waiting')->default(0);
            $table->json('detail')->nullable();
            $table->timestamps();

            $table->unique(['api_key_id', 'message_id']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_mail_receipts');
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->dropUnique(['mail_name']);
            $table->dropColumn(['mail_name', 'mail_senders']);
        });
    }
};
