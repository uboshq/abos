<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৭ (১৯ ডিসেম্বর ২০২৬) — এক কাজে মূল টেকনিশিয়ানের পাশে সহকারী (ServiceTitan multi-tech), প্রত্যেকের আলাদা ঘড়ি।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_helpers — [[JobHelper]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_job_helpers')) {
            return;
        }
        Schema::create('svc_job_helpers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('job_card_id');
            $table->unsignedBigInteger('technician_id');
            $table->timestamp('work_started_at')->nullable();
            $table->timestamps();
            $table->unique(['job_card_id', 'technician_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_helpers');
    }
};
