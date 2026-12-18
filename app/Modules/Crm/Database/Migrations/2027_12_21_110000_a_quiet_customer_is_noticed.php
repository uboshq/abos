<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য-স্কোর আর হারানোর ঝুঁকি (HubSpot Customer Success, Dynamics Customer Insights)।
 *
 * ⓘ রোজ রাতে একটা ছবি ([[CustomerHealth::run()]]): স্কোর ০–১০০, দল (ভালো · নজরে · ঝুঁকিতে), আর প্রতিটি কাটা-যোগের কারণ।
 * ⛔ গ্রাহক শাখা ধরে আলাদা সারি — স্কোরও সেই সারির, এক শাখার কেনাবেচা আরেক শাখার স্কোরে মেশে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_customer_health')) {
            Schema::create('crm_customer_health', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->unsignedTinyInteger('score');
                $table->string('band', 12);
                $table->string('previous_band', 12)->nullable();
                $table->json('reasons');
                $table->timestamp('band_changed_at')->nullable();
                $table->timestamp('computed_at');
                $table->timestamps();

                $table->unique(['company_id', 'customer_id']);
                $table->index(['company_id', 'band', 'score']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_customer_health');
    }
};
