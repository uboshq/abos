<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * লিড কেনার কতটা কাছাকাছি — কোম্পানির নিজের জেতা/হারা লিড থেকে শেখা (CRM ফাঁক-তালিকা: predictive lead scoring; [[LeadChance]])।
 *
 *  - crm_lead_models: কোম্পানিপিছু একটা — কবে শেখা, কয়টা জেতা/হারা থেকে, আর প্রতিটা চিহ্নের ওজন (json)।
 *  - crm_lead_chances: খোলা লিডপিছু একটা — সম্ভাবনা (০–১০০) আর কেন (সবচেয়ে বড় তিনটা টান)। বিক্রির টেবিলে হাত নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_lead_models')) {
            Schema::create('crm_lead_models', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmlm_co_fk')->cascadeOnDelete();
                $table->unsignedInteger('won')->default(0);
                $table->unsignedInteger('lost')->default(0);
                $table->json('weights')->nullable();
                $table->dateTime('trained_at');
                $table->timestamps();
                $table->unique('company_id', 'crmlm_co_uq');
            });
        }

        if (! Schema::hasTable('crm_lead_chances')) {
            Schema::create('crm_lead_chances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmlc_co_fk')->cascadeOnDelete();
                $table->foreignId('lead_id')->constrained('sal_leads', 'id', 'crmlc_lead_fk')->cascadeOnDelete();
                $table->unsignedTinyInteger('chance');
                $table->json('reasons')->nullable();
                $table->dateTime('scored_at');
                $table->timestamps();
                $table->unique('lead_id', 'crmlc_lead_uq');
                $table->index(['company_id', 'chance'], 'crmlc_rank_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_lead_chances');
        Schema::dropIfExists('crm_lead_models');
    }
};
