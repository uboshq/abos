<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৬ (CRM রিভিউ) — কাজের ঘড়ির প্রতিটা চালু-থামা আলাদা সারি ([[WorkSession]]):
 *   কে, কোন কাজে, কখন থেকে কখন। ব্যবহারের হার সময়কালের ভেতরের মিনিট আর সেই সময়ের টেকনিশিয়ান ধরে গোনা হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_work_sessions')) {
            return;
        }
        Schema::create('svc_work_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->foreignId('technician_id')->nullable()->constrained('svc_technicians')->nullOnDelete();
            $t->dateTime('started_at');
            $t->dateTime('ended_at');
            $t->unsignedInteger('minutes');

            $t->index(['company_id', 'ended_at'], 'svc_work_end');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_work_sessions');
    }
};
