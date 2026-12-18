<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ (ছুটি, মজুদ গোনা): এই সময়ে দোকান খোলা থাকে, দেখা যায়, কিন্তু অনলাইনে অর্ডার নেওয়া হয় না;
 * ওপরে বার্তা আর কবে খুলবে ([[ShopPauses]])। দোকানের নিজের সারিতে হাত নেই — আলাদা টেবিল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_shop_pauses')) {
            Schema::create('commerce_shop_pauses', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsp_co2_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsp_sf2_fk')->cascadeOnDelete();
                $table->timestamp('starts_at');
                /* ⓘ খালি = হাতে খোলা পর্যন্ত */
                $table->timestamp('ends_at')->nullable();
                $table->string('message_en', 300);
                $table->string('message_bn', 300)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsp_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['storefront_id', 'is_active'], 'cmsp_sf_ac_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_shop_pauses');
    }
};
