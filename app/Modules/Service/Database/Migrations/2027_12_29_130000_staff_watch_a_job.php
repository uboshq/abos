<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮৯ — কাজ নজরে রাখা (RepairShopr/ServiceTitan-এর "follow / watch a job"): কর্মী নিজে একটা জব নজরে রাখেন,
 *   ধাপ বদলালেই খবর পান — কাউন্টারের কর্মী, ম্যানেজার বা বিক্রেতা যিনি গ্রাহককে কথা দিয়েছেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_job_watchers')) {
            return;
        }
        Schema::create('svc_job_watchers', function (Blueprint $t) {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();

            $t->unique(['job_card_id', 'user_id'], 'svc_job_watcher_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_watchers');
    }
};
