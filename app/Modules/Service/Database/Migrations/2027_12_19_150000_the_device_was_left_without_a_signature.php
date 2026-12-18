<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২০ (১৯ ডিসেম্বর ২০২৬) — জমার সময় গ্রাহকের সই: যন্ত্রের অবস্থা, আনুষঙ্গিক আর শর্ত মেনে নেওয়ার প্রমাণ
 *   (RepairDesk / Zoho FSM-এর "drop-off signature")। ⛔ আগে কেবল একটা টিক — "আমি তো এই দাগ দেখিনি" বললে প্রমাণ ছিল না।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'intake_signature')) {
            return; // ⓘ আবার চালালে ভাঙে না
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->longText('intake_signature')->nullable();
            $table->string('intake_signer', 120)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'intake_signature')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['intake_signature', 'intake_signer']);
        });
    }
};
