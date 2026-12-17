<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৮ — বেঞ্চের অগ্রগতি ([[JobUpdate]]): ধাপ না বদলেও টীকা আর ছবি; "গ্রাহককে দেখাও" হলে ট্র্যাক পাতায়।
 *   ⓘ ধাপের খাতা (svc_job_events) থেকে আলাদা — ওটা থেকে সময় আর ধাপের রিপোর্ট গোনা হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_job_updates')) {
            return;
        }
        Schema::create('svc_job_updates', function (Blueprint $t) {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->string('note', 500);
            $t->json('photo_ids')->nullable();
            $t->boolean('for_customer')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['job_card_id', 'created_at'], 'svc_job_update_when');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_updates');
    }
};
