<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E2 (1 Jan 2028) — প্রাতিষ্ঠানিক ক্রেতা দোকান থেকে দর চাইতে পারতেন না; এখন চাওয়া = বিক্রয়ের নিজের উদ্ধৃতি (খসড়া)।
 * ⓘ এই সারি কেবল জোড়া: কোন দোকান, কোন ক্রেতা, কোন উদ্ধৃতি — দর, সই, মেয়াদ সব বিক্রয়ের উদ্ধৃতিতে ([[QuoteRequests]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_quote_requests')) {
            Schema::create('commerce_quote_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmqr_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmqr_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmqr_cu_fk')->restrictOnDelete();
                $table->foreignId('sales_quotation_id')->constrained('sal_quotations', 'id', 'cmqr_qt_fk')->restrictOnDelete();
                $table->string('note', 500)->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();

                $table->unique('sales_quotation_id', 'cmqr_qt_uq');
                $table->index(['storefront_id', 'customer_id'], 'cmqr_buyer_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_quote_requests');
    }
};
