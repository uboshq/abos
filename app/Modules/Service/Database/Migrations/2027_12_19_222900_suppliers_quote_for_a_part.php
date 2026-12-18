<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪২ — বিশেষ যন্ত্রাংশে সরবরাহকারীদের দর (ServiceTitan-এর "vendor quotes"): জবে লেখা, একটা বাছা;
 *   বিশেষ অর্ডারের চাহিদায় বাছা দর আর সরবরাহকারীর নাম যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_part_quotes')) {
            return;
        }
        Schema::create('svc_part_quotes', function (Blueprint $t) {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('inv_products');
            $t->foreignId('supplier_id')->constrained('suppliers');
            $t->decimal('rate', 18, 4);
            $t->unsignedSmallInteger('lead_days')->nullable();
            $t->string('note', 200)->nullable();
            $t->boolean('chosen')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['job_card_id', 'product_id'], 'svc_part_quote_job');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_part_quotes');
    }
};
