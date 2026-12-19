<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেফারেল (পরিকল্পনার সারি ৪৫; ১৯ ডিসেম্বর ২০২৬; [[\App\Modules\Beauty\Customers\GuestReferrals]])।
 *
 * - bw_referral_rewards — যিনি নিয়ে এলেন তিনি নতুন অতিথির প্রথম পাকা বিলে কত স্টোর-ক্রেডিট পেলেন; এক অতিথির জন্য একবারই
 *   (কোম্পানি + অতিথি ইউনিক), তাই দুবার নিশ্চিত হওয়া বা দ্বিতীয় বিল আরেকটা পুরস্কার দেয় না।
 * ⓘ "কে আনলেন" নিজে গ্রাহকের ঘরে — `customers.referred_by_id` (কাউন্টার আর অনলাইন দোকান একই ঘর পড়ে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_referral_rewards')) {
            Schema::create('bw_referral_rewards', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwref_company_fk')->cascadeOnDelete();
                $t->foreignId('referred_customer_id')->constrained('customers', 'id', 'bwref_referred_fk')->cascadeOnDelete();
                $t->foreignId('referrer_customer_id')->constrained('customers', 'id', 'bwref_referrer_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('sales_invoice_id');
                $t->decimal('amount', 18, 4);
                $t->timestamps();
                $t->unique(['company_id', 'referred_customer_id'], 'bwref_referred_uq');
                $t->index(['company_id', 'referrer_customer_id'], 'bwref_referrer_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_referral_rewards');
    }
};
