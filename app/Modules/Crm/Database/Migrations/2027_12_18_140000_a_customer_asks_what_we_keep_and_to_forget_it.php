<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM — ব্যক্তিগত তথ্যের অনুরোধ (আন্তর্জাতিক মানের ফাঁক, ১৮ ডিসেম্বর ২০২৬): "আমার কী রেখেছেন দেখান" (export) আর "মুছে দিন" (erase)।
 *
 * ⭐ প্রতিটা অনুরোধ খাতায় — কে চাইলেন, কবে, কে করলেন, কী মুছল (গোনা)। মোছা ফেরানো যায় না, তাই সইয়ে ([[PersonalData]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_data_requests')) {
            Schema::create('crm_data_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmdr_co_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->string('request_no', 20);
                $table->unsignedBigInteger('customer_id');
                $table->string('kind', 8);
                $table->string('status', 12);
                $table->string('asked_via', 20);
                $table->string('note', 500)->nullable();
                $table->json('result')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('done_by')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'request_no'], 'crmdr_no_uq');
                $table->index(['company_id', 'customer_id'], 'crmdr_cus_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_data_requests');
    }
};
