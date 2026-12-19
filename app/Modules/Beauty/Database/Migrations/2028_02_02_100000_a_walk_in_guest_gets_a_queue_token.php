<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ওয়াক-ইন লাইন (B0 নকশা ১.২ `bw_queue_tickets`; নমুনা পর্দা ট্যাব ২; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * এক শাখার এক দিনের টোকেন W-01, W-02 … — নম্বর শাখা + দিনে এক (unique দেয়াল, দুই রিসেপশন একসাথে দিলেও এক নম্বর দুবার নয়)।
 * ⓘ কর্মী (`professional_id`) আর বুকিং (`appointment_id`) সারি B1/B2-র টেবিলে — সেগুলো একই রিলিজে আসছে বলে এখানে FK নয়, কেবল নম্বর।
 * ⛔ FK-র নাম `bwq_` দিয়ে — MySQL-এ নাম গোটা ডেটাবেসে এক।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_queue_tickets')) {
            return;
        }

        Schema::create('bw_queue_tickets', function (Blueprint $t): void {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained('companies', 'id', 'bwq_company_fk')->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'bwq_branch_fk')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('number');
            $t->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'bwq_customer_fk')->nullOnDelete();
            $t->string('name', 80)->nullable();
            $t->string('phone', 20)->nullable();
            $t->json('services')->nullable();
            $t->unsignedBigInteger('professional_id')->nullable();
            $t->string('priority', 10)->default('normal');
            $t->string('state', 10)->default('waiting');
            $t->string('source', 10)->default('desk');
            $t->unsignedSmallInteger('eta_min')->nullable();
            $t->string('station', 40)->nullable();
            $t->timestamp('called_at')->nullable();
            $t->timestamp('serving_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->string('left_reason', 120)->nullable();
            $t->unsignedBigInteger('appointment_id')->nullable();
            $t->unsignedBigInteger('sales_invoice_id')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwq_created_by_fk')->nullOnDelete();
            $t->timestamps();

            $t->unique(['branch_id', 'day', 'number'], 'bwq_branch_day_number_unique');
            $t->index(['company_id', 'branch_id', 'day', 'state'], 'bwq_day_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_queue_tickets');
    }
};
