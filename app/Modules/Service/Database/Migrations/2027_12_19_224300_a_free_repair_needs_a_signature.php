<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৩ (১৯ ডিসেম্বর ২০২৬) — বিনা টাকার "গুডউইল" মেরামত: অনুরোধ → সই → কাজ বিনা টাকার ([[Goodwill]])।
 *   ⛔ মালিকের নিয়ম: কোনো ছাড় সই ছাড়া নয় — গুডউইলও ছাড়। ⓘ সই হলে `svc_job_cards.goodwill_at` — তখন কাজে বিল নেই,
 *   যন্ত্রাংশ মজুদ থেকে খরচে (ওয়ারেন্টির একই পথ)। ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_goodwill_requests, svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_goodwill_requests')) {
            Schema::create('svc_goodwill_requests', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('job_card_id')->index();
                $table->decimal('amount', 18, 4)->default(0);
                $table->string('reason', 255);
                $table->string('status', 12)->default('waiting');
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('svc_job_cards', 'goodwill_at')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->timestamp('goodwill_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'goodwill_at')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn('goodwill_at'));
        }
        Schema::dropIfExists('svc_goodwill_requests');
    }
};
