<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty plan rows 17/73 (19 Dec 2026): a guest answers the WhatsApp reminder - "1" confirms, "2" cancels. Every reply
 * Beauty takes is kept here with what was done (or why the desk must look): the desk list reads it, the audit sees it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_inbound_replies')) {
            Schema::create('bw_inbound_replies', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', indexName: 'bwir_company_fk')->cascadeOnDelete();
                $t->foreignId('appointment_id')->nullable()->constrained('bw_appointments', indexName: 'bwir_appointment_fk')->nullOnDelete();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('phone', 20);
                $t->string('body', 500);
                $t->string('answer', 10);
                $t->string('outcome', 20);
                $t->timestamp('seen_at')->nullable();
                $t->uuid('public_id')->unique('bwir_public_uq');
                $t->timestamps();
                $t->index(['company_id', 'outcome', 'seen_at'], 'bwir_desk_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_inbound_replies');
    }
};
