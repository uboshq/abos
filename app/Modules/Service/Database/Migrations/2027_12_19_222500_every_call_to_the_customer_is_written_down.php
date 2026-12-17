<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩২ — গ্রাহকের সাথে যোগাযোগের খাতা: কীভাবে (ফোন/SMS/WhatsApp/সামনে), কী হলো, আবার কবে
 *   (ServiceTitan-এর "communication history", RepairShopr-এর "call log")।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_job_contacts')) {
            return;
        }
        Schema::create('svc_job_contacts', function (Blueprint $t) {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->string('channel', 20);
            $t->string('outcome', 20);
            $t->string('note', 300)->nullable();
            $t->timestamp('next_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['job_card_id', 'id'], 'svc_job_contact_job');
            $t->index(['company_id', 'next_at'], 'svc_job_contact_next');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_contacts');
    }
};
