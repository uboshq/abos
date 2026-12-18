<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৫ (১৯ ডিসেম্বর ২০২৬) — গ্রাহক ট্র্যাক পাতা থেকে যন্ত্র নিতে আসার সময় বাছেন ([[PickupSlots]]);
 *   কাউন্টারে দিনের তালিকা। ⓘ টেবিল [[JobCard]]-এর `$table` = svc_job_cards।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'pickup_slot_at')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->timestamp('pickup_slot_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'pickup_slot_at')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn('pickup_slot_at'));
        }
    }
};
