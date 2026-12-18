<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৩ (১৯ ডিসেম্বর ২০২৬) — টেকনিশিয়ানের কমিশনের হিসাব-পাতা আর "দেওয়া হয়েছে" চিহ্ন ([[CommissionPayouts]]):
 *   একবার দেওয়া কাজ আবার কোনো পাতায় আসে না (`svc_job_cards.commission_payout_id`)।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে ([[CommissionPayout]] = svc_commission_payouts, [[JobCard]] = svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_commission_payouts')) {
            Schema::create('svc_commission_payouts', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('technician_id')->index();
                $table->date('period_from');
                $table->date('period_to');
                $table->unsignedInteger('jobs')->default(0);
                $table->decimal('amount', 18, 4)->default(0);
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('paid_by')->nullable();
                $table->timestamp('paid_at');
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('svc_job_cards', 'commission_payout_id')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->unsignedBigInteger('commission_payout_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'commission_payout_id')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn('commission_payout_id'));
        }
        Schema::dropIfExists('svc_commission_payouts');
    }
};
