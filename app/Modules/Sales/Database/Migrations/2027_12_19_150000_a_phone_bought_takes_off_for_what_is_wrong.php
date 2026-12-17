<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পুরনো কেনার বাদের ছক (নমুনা v2 s4, অমিল ৭৭; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ দোকান নিজে সাজায়, শুরুতে খালি: যাচাইয়ের কোন উত্তরে কত টাকা বাদ — "চার্জার নেই −৳৫০০", "পর্দায় দাগ −৳১,০০০",
 *   আর ব্যাটারিতে ধাপ: "৮০%-এর নিচে −৳১,৫০০", "৬০%-এর নিচে −৳৩,০০০"। একই প্রশ্নে একাধিক মিললে সবচেয়ে বড়টাই খাটে।
 * ⓘ দর = গাইড − বাদ ([[TradeInService::quote()]]); কাগজে সেদিনের দর আর বাদের সারি থাকে — পরে ছক বদলালেও পুরনো কাগজ বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sal_trade_in_deductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            // ⓘ [[BuyBackChecks::QUESTIONS]]-এর চাবি
            $table->string('check_key', 20);
            // ⓘ কোন উত্তরে (ব্যাটারি ছাড়া); ব্যাটারিতে খালি
            $table->string('answer', 10)->nullable();
            // ⓘ ব্যাটারি: এই % -এর নিচে হলে
            $table->unsignedTinyInteger('battery_below')->nullable();
            $table->decimal('amount', 18, 4);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'check_key', 'answer', 'battery_below'], 'sal_tid_company_rule');
        });

        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            // ⓘ সেদিনের দর (গাইড − বাদ) আর বাদের সারি [{label, amount}] — পুরনো কেনায়
            $t->decimal('offer_price', 18, 4)->nullable()->after('asked_price');
            $t->json('deductions')->nullable()->after('offer_price');
        });
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropColumn(['offer_price', 'deductions']);
        });
        Schema::dropIfExists('sal_trade_in_deductions');
    }
};
