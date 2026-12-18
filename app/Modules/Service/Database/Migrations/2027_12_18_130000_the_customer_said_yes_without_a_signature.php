<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কোটেশনে গ্রাহকের সই (১৮ ডিসেম্বর ২০২৬; ServiceTitan/Zoho FSM-এর "estimate sign-off")।
 *
 * ⓘ দোকানে বা লিংকে "হ্যাঁ" বললে পর্দায় আঁকা সই, নাম, ঠিকানা (IP) আর কোটেশনের ছাপ (sha256) — পরে কোটেশন বদলালে ছাপ মেলে না,
 *   তাই কোন কোটেশনে সই হয়েছিল তা প্রমাণ থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'consent_signature')) {
            Schema::table('svc_job_cards', function (Blueprint $t): void {
                $t->longText('consent_signature')->nullable();
                $t->string('consent_signer', 120)->nullable();
                $t->string('consent_ip', 45)->nullable();
                $t->string('consent_hash', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            $t->dropColumn(['consent_signature', 'consent_signer', 'consent_ip', 'consent_hash']);
        });
    }
};
