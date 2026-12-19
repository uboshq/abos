<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেফারেলে নতুন অতিথির নিজের ছাড় (পরিকল্পনার সারি ৪৫; CO, ১৯ ডিসেম্বর ২০২৬; [[\App\Modules\Beauty\Customers\GuestReferrals::welcome()]])।
 *
 * - bw_referral_welcomes — প্রচারের রেফারেল-কুপন থেকে অতিথির নামে দেওয়া একবারের কুপন; প্রথম বিউটি বিলে নিজে বসে
 *   (কোন বিলে বসল `sales_invoice_id`)। এক অতিথির জন্য একবারই।
 * ⓘ কুপনের সব পাহারা (মেয়াদ, একবার, কার নামে) প্রচারের নিজের কুপন-ডেস্কে — এখানে কেবল কোন কোডটা কার।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_referral_welcomes')) {
            Schema::create('bw_referral_welcomes', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwrw_company_fk')->cascadeOnDelete();
                $t->foreignId('customer_id')->constrained('customers', 'id', 'bwrw_customer_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('promotion_id');
                $t->string('code', 40);
                $t->unsignedBigInteger('sales_invoice_id')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'customer_id'], 'bwrw_customer_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_referral_welcomes');
    }
};
