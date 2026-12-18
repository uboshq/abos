<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১১ (১৯ ডিসেম্বর ২০২৬) — যন্ত্র বাইরের মেরামতকারীর কাছে পাঠানো (ServiceTitan/RepairShopr "sublet"):
 * কার কাছে, কবে গেল, কবে ফিরল, কত খরচ — খরচটা কাজের লাভে ([[ServiceReports::profit()]])।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_sublets — [[JobSublet]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_job_sublets')) {
            return;
        }
        Schema::create('svc_job_sublets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('job_card_id')->index();
            $table->string('vendor_name', 150);
            $table->string('vendor_phone', 30)->nullable();
            $table->string('work', 255);
            $table->decimal('cost', 18, 4)->default(0);
            $table->date('expected_on')->nullable();
            $table->timestamp('sent_at');
            $table->timestamp('returned_at')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_sublets');
    }
};
