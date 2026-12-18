<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM C7 — জেতা চুক্তির কৃতিত্ব কার কত (commission split / revenue credit; ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⭐ জেতার দিনে জমে যায়: সুযোগের দলের ভাগ পরে বদলালেও পুরনো চুক্তির কৃতিত্ব বদলায় না (আন্তর্জাতিক নিয়ম — ভাগ বন্ধ চুক্তিতে স্থির)।
 * ⓘ টাকা পয়সায় (পূর্ণসংখ্যা) — ভাগের যোগ ঠিক চুক্তির মূল্য। কমিশনের টাকা নয়: সেটা বিক্রির এক কমিশন-ইঞ্জিনেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_deal_credits')) {
            Schema::create('crm_deal_credits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmdc_co_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->foreignId('won_deal_id')->constrained('crm_won_deals', 'id', 'crmdc_wd_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->unsignedSmallInteger('share_bp');
                $table->bigInteger('credit_paisa');
                $table->date('won_on');
                $table->timestamps();

                $table->unique(['won_deal_id', 'user_id'], 'crmdc_uq');
                $table->index(['company_id', 'won_on', 'user_id'], 'crmdc_month_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_deal_credits');
    }
};
