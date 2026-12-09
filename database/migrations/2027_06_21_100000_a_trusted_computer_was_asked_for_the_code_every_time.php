<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ "এই কম্পিউটারে ৩০ দিন আর চাইবে না" — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ১১–১২; টিক শুরুতে খালি)।
 *
 * ── কেন একটা টেবিল, শুধু কুকি নয় ──────────────────────────────────────
 * ⓘ কুকিতে কেবল একটা এলোমেলো চাবি; এখানে তার sha256। ⛔ কুকি একা হলে ফেরত নেওয়ার পথ থাকত না — কম্পিউটার চুরি
 * গেলে বা অফিস ছাড়লে "এই কম্পিউটারকে আর বিশ্বাস নয়" বলা যেত না। সারি থাকলে প্রোফাইল › আমার ডিভাইস থেকে মোছা যায়,
 * আর পাসওয়ার্ড বদলালে বা দুই ধাপ নতুন করে বসালে সবগুলো একসাথে বাতিল হয় ([[TrustedComputers]])।
 *
 * ⓘ কোম্পানির ঘর নেই: বিশ্বাসটা মানুষের, কোম্পানির নয় — এক মানুষ কয়েক কোম্পানিতে থাকলেও কম্পিউটার একটাই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trusted_computers')) {
            return;
        }

        Schema::create('trusted_computers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // ⛔ কেবল ছাপ — আসল চাবিটা কেবল ঐ ব্রাউজারের কুকিতে
            $table->char('token_hash', 64)->unique();
            // ⓘ "Chrome · Windows" — তালিকায় চেনার জন্য, ঢোকার সময়ের ব্রাউজার থেকে
            $table->string('label', 120);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_computers');
    }
};
