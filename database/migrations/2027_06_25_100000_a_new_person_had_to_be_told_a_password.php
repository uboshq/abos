<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ লগইনের আমন্ত্রণ — অ্যাডমিন একটা একবারের লিংক বানান, নতুন মানুষ সেটা খুলে নিজের Google / Microsoft / অফিসের
 * অ্যাকাউন্ট জোড়েন বা নিজের পাসওয়ার্ড বসান (নমুনা, ৯ ডিসেম্বর ২০২৬; সমন্বয়কের আদেশ: খোলা লগইনের কাজ, দফা ১;
 * [[InviteLinks]])। ⓘ আগে অ্যাডমিনকে পাসওয়ার্ড বানিয়ে মুখে বা WhatsApp-এ বলতে হত — পাসওয়ার্ডটা দুইজন জানতেন।
 *
 *   user_invites  ⛔ লিংকের চাবি কেবল sha256 — আসলটা একবারই অ্যাডমিনের পর্দায়; ৭২ ঘণ্টা; একবারই (used_at);
 *                 নতুন লিংক আগের খোলাটা বাতিল করে (revoked_at); কীভাবে খরচ হলো (`password` / provider)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_invites')) {
            return;
        }

        Schema::create('user_invites', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // ⛔ কেবল ছাপ — লিংকের ৪৩ অক্ষরের চাবি কোথাও লেখা থাকে না
            $table->char('token_hash', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            // ⓘ password · google · microsoft · oidc
            $table->string('used_how', 12)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invites');
    }
};
