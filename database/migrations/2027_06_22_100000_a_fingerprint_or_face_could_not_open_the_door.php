<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ আঙুল বা মুখ দিয়ে ঢোকা (passkey, WebAuthn) — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৩, ১৪–১৮, ২০, ২৭)।
 *
 * ── কী থাকে, কী থাকে না ──────────────────────────────────────────────
 * ⓘ কেবল **সর্বজনীন চাবি** — কম্পিউটার বা ফোনের নিজের তালা (Windows Hello, Touch ID, Android) গোপন চাবিটা কোনোদিন বাইরে
 *   দেয় না। ⛔ তাই এই টেবিল ফাঁস হলেও কেউ ঢুকতে পারেন না: সর্বজনীন চাবি দিয়ে সই যাচাই হয়, সই বানানো যায় না।
 * ⓘ `credential_id` আসে যন্ত্র থেকে (৬৪৪ বাইট পর্যন্ত হতে পারে) — খোঁজা হয় তার sha256 দিয়ে (`credential_hash`, অনন্য)।
 * ⓘ `sign_count` — যন্ত্রের নিজের গোনা; পেছনে গেলে চাবিটা নকল হয়েছে বলে ধরা হয় (WebAuthn §6.1.1)।
 * ⓘ `source` — লাইব্রেরির পুরো রেকর্ড (web-auth/webauthn-lib), যাচাইয়ের সময় যেমন ছিল তেমন ফেরত লাগে।
 *
 * ⭐ `users.passkey_offer_off_at` — "আর জিজ্ঞেস করবেন না" (পর্দা ১৪); "এখন না" কেবল সেশনে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('passkeys')) {
            Schema::create('passkeys', function (Blueprint $table): void {
                $table->id();
                $table->uuid('public_id')->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->char('credential_hash', 64)->unique();
                $table->text('credential_id');
                $table->json('source');
                $table->unsignedBigInteger('sign_count')->default(0);
                // ⓘ "Chrome · Windows" — যোগ করার সময়ের ব্রাউজার থেকে; প্রোফাইল › আমার ডিভাইস-এ চেনার জন্য
                $table->string('label', 120);
                $table->string('aaguid', 36)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index('user_id');
            });
        }

        if (! Schema::hasColumn('users', 'passkey_offer_off_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('passkey_offer_off_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');

        if (Schema::hasColumn('users', 'passkey_offer_off_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('passkey_offer_off_at');
            });
        }
    }
};
