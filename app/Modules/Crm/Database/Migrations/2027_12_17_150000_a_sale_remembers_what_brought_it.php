<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM বাড়তি অংশ — কোন বিক্রি কিসে এল (attribution, ১৭ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক, C6):
 * জেতা চুক্তির আগের ছোঁয়াগুলো (প্রচারণার বার্তা, ওয়েবসাইটের ফর্ম, নতুন কথোপকথন) আর প্রতিটার ভাগ — তিন ধরনে
 * (first / last / linear)। একটা চুক্তি, এক ধরন — একবারই লেখা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_attributions')) {
            Schema::create('crm_attributions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmat_co_fk')->cascadeOnDelete();
                $table->foreignId('won_deal_id')->constrained('crm_won_deals', 'id', 'crmat_wd_fk')->cascadeOnDelete();
                $table->string('model', 8);
                $table->string('touch_type', 12);
                $table->unsignedBigInteger('touch_id');
                $table->string('source_key', 60);
                $table->timestamp('touched_at');
                $table->decimal('share', 7, 4);
                $table->decimal('amount', 18, 2);

                $table->unique(['won_deal_id', 'model', 'touch_type', 'touch_id'], 'crmat_uq');
                $table->index(['company_id', 'model', 'source_key'], 'crmat_src_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_attributions');
    }
};
