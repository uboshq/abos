<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ Google, Microsoft আর অফিসের SSO দিয়ে ঢোকা, আর ফোনের অ্যাপ-PIN — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬
 * (পর্দা ১, ২৩–২৫, ২৮); মালিকের আদেশ ৮ ডিসেম্বর ২০২৬ ("গুগল মাইক্রোসফট আর এসএসও দিয়ে লগইন … করে ফেলো")।
 * নকশা NEXUS-এর (main 4e15e7e74, V872) — নাম আর গড়ন ABOS-এর নিজের ([[SingleSignOn]])।
 *
 *   sso_apps        কোম্পানির নিজের অ্যাপ — Google, Microsoft (Entra ID) বা অফিসের OIDC (Okta, Google Workspace …);
 *                   প্রশাসক একবার বসান, ⛔ গোপন চাবি এনক্রিপ্ট করা, আর কখনো পর্দায় ফেরে না। Microsoft-এ tenant বাধ্যতামূলক —
 *                   কেবল সেই প্রতিষ্ঠানের অ্যাকাউন্ট ঢোকে।
 *   user_sso_links  একজন মানুষের Google/Microsoft/SSO অ্যাকাউন্ট — মানুষটি নিজে জোড়েন, ভিতরে থেকে, আবার পাসওয়ার্ড দিয়ে।
 *                   ⛔ ঢোকার সময় খোঁজা কেবল (কোম্পানি, provider, issuer, subject) দিয়ে — ইমেইল দিয়ে কখনো নয় ("nOAuth"):
 *                   যে provider যে-কোনো ঠিকানা বসাতে দেয়, সেখানে ইমেইল মেলানো মানে অন্যের অ্যাকাউন্ট খুলে দেওয়া।
 *   sso_states      provider-এর পাতায় একবার যাওয়া-আসা — কেন (login/link), PKCE verifier, nonce; দশ মিনিট, একবার।
 *   sso_tickets     যাওয়া-আসা প্রমাণিত — পাঁচ মিনিটের একবারের টিকিট, কেবল sha256; ⛔ খরচ হয় দুই ধাপ পেরোনোর পরে।
 *
 * ⭐ sync_devices-এ PIN — ফোনের অ্যাপ PIN দিয়ে খোলে (পর্দা ২৩): কেবল bcrypt ছাপ, ভুলের গোনা; ৫ ভুলে ফোনের চাবি বাতিল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sso_apps')) {
            Schema::create('sso_apps', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                // ⓘ google · microsoft · oidc
                $table->string('provider', 12);
                $table->string('client_id', 200);
                // ⛔ encrypted cast — খাতায়ও ঢাকা ([[AuditEngine]])
                $table->text('client_secret');
                // ⓘ Microsoft-এর প্রতিষ্ঠানের GUID; অন্য দুইটায় খালি
                $table->string('tenant', 100)->nullable();
                // ⓘ অফিসের OIDC-র issuer (https://…); Google/Microsoft-এ খালি — সেগুলোর issuer কোডে জানা
                $table->string('issuer', 255)->nullable();
                // ⓘ "univer.com.bd" — লগইনের ঘরে এই ডোমেইনের ইমেইল লিখলে এই কোম্পানির অ্যাপ (পর্দা ২৮)
                $table->string('domain', 120)->nullable();
                $table->boolean('enabled')->default(true);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'provider']);
                $table->index('domain');
            });
        }

        if (! Schema::hasTable('user_sso_links')) {
            Schema::create('user_sso_links', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('provider', 12);
                $table->string('issuer', 255);
                $table->string('subject', 255);
                // ⓘ জোড়ার সময় provider যা বলেছিল — কেবল দেখানোর জন্য ("alamin@univer.com.bd · Google"), ⛔ খোঁজায় কখনো নয়
                $table->string('email', 191)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                // ⛔ একটা বাইরের অ্যাকাউন্ট এক কোম্পানিতে একজনেরই — ঢোকার খোঁজা ঠিক এই চারটা দিয়ে
                $table->unique(['company_id', 'provider', 'issuer', 'subject'], 'sso_links_identity_unique');
                // ⓘ একজনের এক provider-এ একটাই জোড়া — নতুন জোড়া পুরনোটা সরিয়ে বসে
                $table->unique(['company_id', 'user_id', 'provider'], 'sso_links_one_per_person_unique');
            });
        }

        if (! Schema::hasTable('sso_states')) {
            Schema::create('sso_states', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                // ⓘ ৪৮ অক্ষরের hex — provider-এর পাতায় যায়, ফেরে; ব্রাউজারের সেশনেও বাঁধা
                $table->char('state', 48)->unique();
                $table->string('purpose', 8);
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('provider', 12);
                $table->string('code_verifier', 128);
                $table->string('nonce', 64);
                $table->timestamp('created_at')->useCurrent();
                $table->timestamp('used_at')->nullable();

                $table->index(['company_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('sso_tickets')) {
            Schema::create('sso_tickets', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->char('ticket_hash', 64)->unique();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('link_id')->constrained('user_sso_links')->cascadeOnDelete();
                $table->timestamp('created_at')->useCurrent();
                $table->timestamp('used_at')->nullable();

                $table->index(['company_id', 'created_at']);
            });
        }

        if (! Schema::hasColumn('sync_devices', 'pin_hash')) {
            Schema::table('sync_devices', function (Blueprint $table): void {
                $table->string('pin_hash', 255)->nullable();
                $table->unsignedTinyInteger('pin_tries')->default(0);
                $table->timestamp('pin_set_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_tickets');
        Schema::dropIfExists('sso_states');
        Schema::dropIfExists('user_sso_links');
        Schema::dropIfExists('sso_apps');

        if (Schema::hasColumn('sync_devices', 'pin_hash')) {
            Schema::table('sync_devices', function (Blueprint $table): void {
                $table->dropColumn(['pin_hash', 'pin_tries', 'pin_set_at']);
            });
        }
    }
};
