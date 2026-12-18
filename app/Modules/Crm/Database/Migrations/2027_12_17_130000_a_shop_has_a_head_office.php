<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM বাড়তি অংশ — অ্যাকাউন্টের ধাপক্রম (১৭ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক, C2+):
 * একটা গ্রাহকের ওপরে তার প্রধান কার্যালয় (যেমন চেইন দোকানের হেড অফিস) — শুধু সম্পর্ক।
 *
 * ⛔ মালিকের নিয়ম (১২ ডিসেম্বর): একই গ্রাহক প্রতি শাখায় আলাদা ID, আলাদা হিসাব — তাই ওপর-নিচ একই শাখার ভেতরেই,
 *    আর এখানে টাকার কোনো যোগফল নেই; হিসাব প্রত্যেকের নিজের খাতায়ই থাকে।
 * ⓘ Customer মডিউলের টেবিলে হাত না দিয়ে CRM-এর নিজের টেবিলে — এক গ্রাহকের একটাই ওপর।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_account_parents')) {
            Schema::create('crm_account_parents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmap_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmap_cus_fk')->cascadeOnDelete();
                $table->foreignId('parent_customer_id')->constrained('customers', 'id', 'crmap_par_fk')->cascadeOnDelete();
                $table->foreignId('set_by')->nullable()->constrained('users', 'id', 'crmap_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('customer_id', 'crmap_one_uq');
                $table->index('parent_customer_id', 'crmap_par_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_account_parents');
    }
};
