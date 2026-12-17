<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৮ — বিমা কোম্পানির দাবির খাতা: কোন বিমা, পলিসি, দাবি নং, কত চাওয়া, কত অনুমোদিত,
 *   গ্রাহকের ভাগ (excess), অবস্থা। ⛔ শুধু খাতা — বিল বা হিসাবে হাত দেয় না। এক কাজে একটা দাবি।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_insurance_claims')) {
            Schema::create('svc_insurance_claims', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('job_card_id')->unique()->constrained('svc_job_cards')->cascadeOnDelete();
                $t->string('insurer', 120);
                $t->string('policy_no', 60);
                $t->string('claim_no', 60)->nullable();
                $t->string('state', 20)->default('filed');
                $t->decimal('claimed_amount', 14, 4);
                $t->decimal('approved_amount', 14, 4)->nullable();
                $t->decimal('excess', 14, 4)->nullable();
                $t->date('filed_on');
                $t->date('decided_on')->nullable();
                $t->string('note', 300)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'state'], 'svc_ins_state');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_insurance_claims');
    }
};
